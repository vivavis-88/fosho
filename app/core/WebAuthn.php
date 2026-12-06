<?php

declare(strict_types=1);

class WebAuthn
{
    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw new RuntimeException('Invalid base64url encoding.');
        }
        return $decoded;
    }

    public static function generateChallenge(int $bytes = 32): string
    {
        return self::base64UrlEncode(random_bytes($bytes));
    }

    public static function getRpId(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $host = preg_replace('/:\d+$/', '', $host);
        return strtolower(trim($host)) ?: 'localhost';
    }

    public static function getExpectedOrigins(): array
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
        $scheme = $isHttps ? 'https' : 'http';
        $origins = [
            $scheme . '://' . $host,
            'http://' . $host,
            'https://' . $host,
        ];
        return array_values(array_unique($origins));
    }

    public static function verifyRegistration(array $payload, string $expectedChallenge): array
    {
        $clientDataRaw = self::base64UrlDecode((string) ($payload['clientDataJSON'] ?? ''));
        $attestationRaw = self::base64UrlDecode((string) ($payload['attestationObject'] ?? ''));

        $clientData = json_decode($clientDataRaw, true);
        if (!is_array($clientData)) {
            throw new RuntimeException('Invalid clientDataJSON.');
        }

        if (($clientData['type'] ?? '') !== 'webauthn.create') {
            throw new RuntimeException('Unexpected WebAuthn ceremony type.');
        }

        if (!hash_equals($expectedChallenge, (string) ($clientData['challenge'] ?? ''))) {
            throw new RuntimeException('Passkey challenge mismatch. Please try again.');
        }

        $origin = (string) ($clientData['origin'] ?? '');
        if (!in_array($origin, self::getExpectedOrigins(), true)) {
            throw new RuntimeException('Passkey origin mismatch.');
        }

        $offset = 0;
        $attestation = self::cborDecode($attestationRaw, $offset);
        if (!is_array($attestation) || !isset($attestation['authData'])) {
            throw new RuntimeException('Invalid attestation object.');
        }

        $authData = (string) $attestation['authData'];
        if (strlen($authData) < 55) {
            throw new RuntimeException('Authenticator data is too short.');
        }

        $rpIdHash = substr($authData, 0, 32);
        $expectedRpHash = hash('sha256', self::getRpId(), true);
        if (!hash_equals($expectedRpHash, $rpIdHash)) {
            throw new RuntimeException('Relying party ID mismatch.');
        }

        $flags = ord($authData[32]);
        $userPresent = ($flags & 0x01) !== 0;
        $attestedCredDataIncluded = ($flags & 0x40) !== 0;
        if (!$userPresent || !$attestedCredDataIncluded) {
            throw new RuntimeException('Authenticator did not return attested credential data.');
        }

        $signCount = unpack('N', substr($authData, 33, 4))[1];
        $credIdLen = unpack('n', substr($authData, 53, 2))[1];
        if (strlen($authData) < 55 + $credIdLen) {
            throw new RuntimeException('Truncated credential ID.');
        }

        $credIdRaw = substr($authData, 55, $credIdLen);
        $coseRaw = substr($authData, 55 + $credIdLen);
        $coseOffset = 0;
        $coseKey = self::cborDecode($coseRaw, $coseOffset);

        if (!is_array($coseKey)) {
            throw new RuntimeException('Invalid COSE public key.');
        }

        $alg = (int) ($coseKey[3] ?? -7);
        $pem = self::coseKeyToPem($coseKey);

        return [
            'credential_id' => self::base64UrlEncode($credIdRaw),
            'public_key_pem' => $pem,
            'cose_alg' => $alg,
            'sign_count' => (int) $signCount,
        ];
    }

    public static function verifyAssertion(
        array $payload,
        string $expectedChallenge,
        string $publicKeyPem,
        int $coseAlg,
        int $storedSignCount
    ): int {
        $clientDataRaw = self::base64UrlDecode((string) ($payload['clientDataJSON'] ?? ''));
        $authData = self::base64UrlDecode((string) ($payload['authenticatorData'] ?? ''));
        $signature = self::base64UrlDecode((string) ($payload['signature'] ?? ''));

        $clientData = json_decode($clientDataRaw, true);
        if (!is_array($clientData)) {
            throw new RuntimeException('Invalid clientDataJSON.');
        }

        if (($clientData['type'] ?? '') !== 'webauthn.get') {
            throw new RuntimeException('Unexpected WebAuthn assertion type.');
        }

        if (!hash_equals($expectedChallenge, (string) ($clientData['challenge'] ?? ''))) {
            throw new RuntimeException('Passkey challenge mismatch. Please try again.');
        }

        $origin = (string) ($clientData['origin'] ?? '');
        if (!in_array($origin, self::getExpectedOrigins(), true)) {
            throw new RuntimeException('Passkey origin mismatch.');
        }

        if (strlen($authData) < 37) {
            throw new RuntimeException('Invalid authenticator data.');
        }

        $rpIdHash = substr($authData, 0, 32);
        $expectedRpHash = hash('sha256', self::getRpId(), true);
        if (!hash_equals($expectedRpHash, $rpIdHash)) {
            throw new RuntimeException('Relying party ID mismatch.');
        }

        $flags = ord($authData[32]);
        if (($flags & 0x01) === 0) {
            throw new RuntimeException('User presence check failed.');
        }

        $signCount = (int) unpack('N', substr($authData, 33, 4))[1];
        if ($storedSignCount > 0 && $signCount > 0 && $signCount <= $storedSignCount) {
            throw new RuntimeException('Passkey signature counter check failed.');
        }

        $clientDataHash = hash('sha256', $clientDataRaw, true);
        $signedData = $authData . $clientDataHash;

        $opensslAlg = match ($coseAlg) {
            -35 => OPENSSL_ALGO_SHA384,
            -36 => OPENSSL_ALGO_SHA512,
            default => OPENSSL_ALGO_SHA256,
        };

        $verified = openssl_verify($signedData, $signature, $publicKeyPem, $opensslAlg);
        if ($verified !== 1) {
            throw new RuntimeException('Passkey signature verification failed.');
        }

        return $signCount;
    }

    private static function coseKeyToPem(array $cose): string
    {
        $kty = (int) ($cose[1] ?? 0);

        if ($kty === 2) {
            // EC2 P-256 (ES256)
            $x = (string) ($cose[-2] ?? '');
            $y = (string) ($cose[-3] ?? '');
            if (strlen($x) !== 32 || strlen($y) !== 32) {
                throw new RuntimeException('Unsupported EC2 key coordinates.');
            }
            // DER SPKI header for id-ecPublicKey + prime256v1 (26 bytes) + 0x04 || X || Y
            $derHeader = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
            $der = $derHeader . "\x04" . $x . $y;
            return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        }

        if ($kty === 3) {
            // RSA (RS256)
            $n = (string) ($cose[-1] ?? '');
            $e = (string) ($cose[-2] ?? '');
            if ($n === '' || $e === '') {
                throw new RuntimeException('Invalid RSA public key parameters.');
            }
            $nDer = self::asn1Integer($n);
            $eDer = self::asn1Integer($e);
            $rsaPubKey = self::asn1Sequence($nDer . $eDer);
            $bitString = "\x03" . self::asn1Length(strlen($rsaPubKey) + 1) . "\x00" . $rsaPubKey;
            $algoId = hex2bin('300d06092a864886f70d0101010500');
            $spki = self::asn1Sequence($algoId . $bitString);
            return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
        }

        throw new RuntimeException('Unsupported passkey key type.');
    }

    private static function asn1Length(int $len): string
    {
        if ($len < 128) {
            return chr($len);
        }
        $bytes = '';
        while ($len > 0) {
            $bytes = chr($len & 0xff) . $bytes;
            $len >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private static function asn1Integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '' || (ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . self::asn1Length(strlen($bytes)) . $bytes;
    }

    private static function asn1Sequence(string $content): string
    {
        return "\x30" . self::asn1Length(strlen($content)) . $content;
    }

    private static function cborDecode(string $data, int &$offset): mixed
    {
        if ($offset >= strlen($data)) {
            throw new RuntimeException('Unexpected end of CBOR data.');
        }

        $initial = ord($data[$offset++]);
        $major = $initial >> 5;
        $info = $initial & 0x1f;

        $val = self::cborReadLength($data, $offset, $info);

        switch ($major) {
            case 0: // unsigned int
                return $val;
            case 1: // negative int
                return -1 - $val;
            case 2: // byte string
            case 3: // text string
                $str = substr($data, $offset, $val);
                $offset += $val;
                return $str;
            case 4: // array
                $arr = [];
                for ($i = 0; $i < $val; $i++) {
                    $arr[] = self::cborDecode($data, $offset);
                }
                return $arr;
            case 5: // map
                $map = [];
                for ($i = 0; $i < $val; $i++) {
                    $k = self::cborDecode($data, $offset);
                    $v = self::cborDecode($data, $offset);
                    $map[$k] = $v;
                }
                return $map;
            case 6: // tag
                return self::cborDecode($data, $offset);
            case 7: // simple / float
                if ($info === 20) return false;
                if ($info === 21) return true;
                if ($info === 22) return null;
                return null;
            default:
                throw new RuntimeException('Unsupported CBOR major type.');
        }
    }

    private static function cborReadLength(string $data, int &$offset, int $info): int
    {
        if ($info < 24) {
            return $info;
        }
        if ($info === 24) {
            return ord($data[$offset++]);
        }
        if ($info === 25) {
            $v = unpack('n', substr($data, $offset, 2))[1];
            $offset += 2;
            return (int) $v;
        }
        if ($info === 26) {
            $v = unpack('N', substr($data, $offset, 4))[1];
            $offset += 4;
            return (int) $v;
        }
        if ($info === 27) {
            $v = unpack('J', substr($data, $offset, 8))[1];
            $offset += 8;
            return (int) $v;
        }
        throw new RuntimeException('Unsupported CBOR additional info.');
    }
}
