<?php

declare(strict_types=1);

class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
    }

    public static function isLoggedIn(): bool
    {
        self::start();
        return isset($_SESSION['user']['user_id']);
    }

    public static function loginUser(array $user): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'user_id' => (int) $user['user_id'],
            'full_name' => $user['full_name'],
            'username' => $user['username'] ?? null,
            'email' => (string) ($user['email'] ?? ''),
            'role_name' => $user['role_name'],
            'rider_id' => isset($user['rider_id']) ? (int) $user['rider_id'] : null,
            'customer_id' => isset($user['customer_id']) ? (int) $user['customer_id'] : null,
        ];
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function user(): ?array
    {
        self::start();
        return $_SESSION['user'] ?? null;
    }

    public static function userId(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['user_id'] : null;
    }

    public static function riderId(): ?int
    {
        $user = self::user();
        return ($user && !empty($user['rider_id'])) ? (int) $user['rider_id'] : null;
    }

    public static function customerId(): ?int
    {
        $user = self::user();
        return ($user && !empty($user['customer_id'])) ? (int) $user['customer_id'] : null;
    }

    public static function role(): string
    {
        $user = self::user();
        return $user['role_name'] ?? '';
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'Administrator';
    }

    public static function isRider(): bool
    {
        return self::role() === 'Rider';
    }

    public static function isCustomer(): bool
    {
        return self::role() === 'Customer';
    }

    public static function setFlash(string $type, string $message): void
    {
        self::start();
        $_SESSION['flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    public static function getFlash(): ?array
    {
        self::start();
        if (!isset($_SESSION['flash'])) {
            return null;
        }
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }

    public static function csrfToken(): string
    {
        self::start();
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::start();
        $expected = (string) ($_SESSION['_csrf_token'] ?? '');
        if ($expected === '' || $token === null || $token === '') {
            return false;
        }
        return hash_equals($expected, $token);
    }

    /**
     * Issue a short-lived one-time submission token to prevent accidental double-submit duplicates.
     */
    public static function issueFormNonce(string $scope = 'default'): string
    {
        self::start();
        if (!isset($_SESSION['_form_nonces']) || !is_array($_SESSION['_form_nonces'])) {
            $_SESSION['_form_nonces'] = [];
        }
        // Prune expired nonces (> 2 hours) and cap bucket size
        $now = time();
        foreach ($_SESSION['_form_nonces'] as $k => $meta) {
            if (($now - (int) ($meta['ts'] ?? 0)) > 7200) {
                unset($_SESSION['_form_nonces'][$k]);
            }
        }
        if (count($_SESSION['_form_nonces']) > 60) {
            $_SESSION['_form_nonces'] = array_slice($_SESSION['_form_nonces'], -40, null, true);
        }

        $nonce = bin2hex(random_bytes(16));
        $_SESSION['_form_nonces'][$nonce] = ['scope' => $scope, 'ts' => $now];
        return $nonce;
    }

    /**
     * Consume a one-time submission token. Returns true if valid and first use, false on replay.
     */
    public static function consumeFormNonce(?string $nonce, string $scope = 'default'): bool
    {
        self::start();
        if ($nonce === null || $nonce === '') {
            return true; // Backwards-compatible when a form omits nonce
        }
        if (empty($_SESSION['_form_nonces'][$nonce])) {
            return false;
        }
        $meta = $_SESSION['_form_nonces'][$nonce];
        unset($_SESSION['_form_nonces'][$nonce]);
        return ($meta['scope'] ?? '') === $scope;
    }

    /**
     * Rider-selected active service area (strictly separate from customer delivery destination).
     */
    public static function getRiderServiceArea(): ?array
    {
        self::start();
        return isset($_SESSION['_rider_service_area']) && is_array($_SESSION['_rider_service_area'])
            ? $_SESSION['_rider_service_area']
            : null;
    }

    public static function setRiderServiceArea(array $area): void
    {
        self::start();
        $_SESSION['_rider_service_area'] = [
            'city' => trim((string) ($area['city'] ?? '')),
            'province' => trim((string) ($area['province'] ?? '')),
            'center_lat' => (float) ($area['center_lat'] ?? 0),
            'center_lng' => (float) ($area['center_lng'] ?? 0),
            'radius_km' => max(2.0, min(60.0, (float) ($area['radius_km'] ?? 15))),
            'strict_bounds' => !isset($area['strict_bounds']) || (bool) $area['strict_bounds'],
        ];
    }

    public static function clearRiderServiceArea(): void
    {
        self::start();
        unset($_SESSION['_rider_service_area']);
    }
}
