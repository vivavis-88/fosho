<?php

declare(strict_types=1);

class AuthCode extends BaseModel
{
    protected string $table = 'auth_codes';
    protected string $primaryKey = 'code_id';

    public function issue(int $userId, string $purpose, string $targetEmail, int $ttlMinutes = 10): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = password_hash($code, PASSWORD_BCRYPT);

        try {
            $this->db->prepare(
                'UPDATE auth_codes SET used_at = NOW() WHERE user_id = :uid AND purpose = :purpose AND used_at IS NULL'
            )->execute([
                ':uid' => $userId,
                ':purpose' => $purpose,
            ]);

            $stmt = $this->db->prepare(
                "INSERT INTO auth_codes (user_id, purpose, target_email, code_hash, expires_at)
                 VALUES (:uid, :purpose, :target_email, :code_hash, NOW() + (:ttl || ' minutes')::interval)"
            );
            $stmt->execute([
                ':uid' => $userId,
                ':purpose' => $purpose,
                ':target_email' => strtolower(trim($targetEmail)),
                ':code_hash' => $hash,
                ':ttl' => (string) max(1, $ttlMinutes),
            ]);

            return $code;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to generate verification code.');
        }
    }

    public function verify(int $userId, string $purpose, string $code): array
    {
        $cleanCode = preg_replace('/\D+/', '', trim($code));
        if (strlen($cleanCode) !== 6) {
            return ['ok' => false, 'error' => 'Please enter the 6-digit verification code.'];
        }

        try {
            $stmt = $this->db->prepare(
                'SELECT code_id, code_hash, attempts, expires_at
                 FROM auth_codes
                 WHERE user_id = :uid
                   AND purpose = :purpose
                   AND used_at IS NULL
                 ORDER BY code_id DESC
                 LIMIT 1'
            );
            $stmt->execute([
                ':uid' => $userId,
                ':purpose' => $purpose,
            ]);
            $row = $stmt->fetch();

            if (!$row) {
                return ['ok' => false, 'error' => 'No active verification code found. Please request a new code.'];
            }

            if (strtotime((string) $row['expires_at']) < time()) {
                $this->db->prepare('UPDATE auth_codes SET used_at = NOW() WHERE code_id = :id')
                    ->execute([':id' => (int) $row['code_id']]);
                return ['ok' => false, 'error' => 'This verification code has expired. Please request a new code.'];
            }

            if ((int) $row['attempts'] >= 5) {
                $this->db->prepare('UPDATE auth_codes SET used_at = NOW() WHERE code_id = :id')
                    ->execute([':id' => (int) $row['code_id']]);
                return ['ok' => false, 'error' => 'Too many incorrect attempts. Please request a new code.'];
            }

            if (!password_verify($cleanCode, (string) $row['code_hash'])) {
                $this->db->prepare('UPDATE auth_codes SET attempts = attempts + 1 WHERE code_id = :id')
                    ->execute([':id' => (int) $row['code_id']]);
                return ['ok' => false, 'error' => 'Invalid verification code. Please try again.'];
            }

            $this->db->prepare('UPDATE auth_codes SET used_at = NOW() WHERE code_id = :id')
                ->execute([':id' => (int) $row['code_id']]);

            return ['ok' => true, 'error' => ''];
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to verify code.');
        }
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email));
        if (count($parts) !== 2) {
            return $email;
        }
        $local = $parts[0];
        $domain = $parts[1];
        $prefix = substr($local, 0, min(2, strlen($local)));
        return $prefix . '***@' . $domain;
    }
}
