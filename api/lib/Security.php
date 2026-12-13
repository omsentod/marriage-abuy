<?php
declare(strict_types=1);

/**
 * Security utilities: headers, hardened session cookies, CSRF validation, method allowlist, and rate limiting.
 */
final class Security
{
    private const SESSION_TTL_SECONDS = 7200; // 2 hours inactivity timeout

    public static function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        return false;
    }

    public static function sendSecurityHeaders(bool $isJson = true): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header(
            "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; " .
            "img-src 'self' data:; font-src 'self' data:; connect-src 'self'; " .
            "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'"
        );
        if ($isJson) {
            header('Content-Type: application/json; charset=utf-8');
        } else {
            header('Content-Type: text/html; charset=utf-8');
        }
    }

    public static function startHardenedSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = self::isHttpsRequest();
        // TODO(security): __Host- prefix requires HTTPS Secure cookie; plain HTTP localhost uses abuy_sess so local MAMP testing remains functional.
        $sessionName = $isHttps ? '__Host-abuy_sess' : 'abuy_sess';
        session_name($sessionName);

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_start();

        $now = time();
        if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > self::SESSION_TTL_SECONDS) {
            self::destroySession();
            session_start();
        }
        $_SESSION['last_activity'] = $now;

        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function destroySession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?: '/',
                    'secure' => (bool) $params['secure'],
                    'httponly' => true,
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }
        session_destroy();
    }

    public static function getCsrfToken(): string
    {
        return (string) ($_SESSION['csrf_token'] ?? '');
    }

    public static function rotateCsrfToken(): string
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf_token'];
    }

    public static function requireMethod(array $allowed): string
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, $allowed, true)) {
            self::jsonError('Method not allowed', 405);
        }
        return $method;
    }

    public static function isAuthenticated(): bool
    {
        return !empty($_SESSION['admin_user_id']) && !empty($_SESSION['admin_username']);
    }

    public static function requireAuth(): int
    {
        if (!self::isAuthenticated()) {
            self::jsonError('Autentikasi diperlukan. Silakan login kembali.', 401);
        }
        return (int) $_SESSION['admin_user_id'];
    }

    public static function requireCsrf(?string $fallbackBodyToken = null): void
    {
        $sessionToken = self::getCsrfToken();
        $headerToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $postToken = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
        $candidate = $headerToken !== '' ? $headerToken : ($postToken !== '' ? $postToken : (string) ($fallbackBodyToken ?? ''));

        if ($sessionToken === '' || $candidate === '' || !hash_equals($sessionToken, $candidate)) {
            self::jsonError('Token CSRF tidak valid atau kedaluwarsa. Muat ulang halaman.', 403);
        }
    }

    public static function readJsonBody(int $maxBytes = 1048576): array
    {
        $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($raw === false) {
            self::jsonError('Gagal membaca payload permintaan.', 400);
        }
        if (strlen($raw) > $maxBytes) {
            self::jsonError('Ukuran payload melebihi batas.', 413);
        }
        if (trim($raw) === '') {
            return [];
        }
        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            self::jsonError('Format JSON tidak valid.', 400);
        }
        if (!is_array($decoded)) {
            self::jsonError('Payload JSON harus berupa objek.', 400);
        }
        return $decoded;
    }

    public static function getClientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public static function checkRateLimit(PDO $pdo, string $bucket, int $maxAttempts, int $windowSeconds, int $lockSeconds = 0): void
    {
        $rateKey = hash('sha256', $bucket . '|' . self::getClientIp());
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $nowStr = $now->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare('SELECT attempts, window_start, locked_until FROM login_rate_limits WHERE rate_key = ?');
        $stmt->execute([$rateKey]);
        $row = $stmt->fetch();

        if ($row && !empty($row['locked_until'])) {
            $lockedUntil = new DateTimeImmutable((string) $row['locked_until'], new DateTimeZone('UTC'));
            if ($lockedUntil > $now) {
                $retryAfter = $lockedUntil->getTimestamp() - $now->getTimestamp();
                header('Retry-After: ' . max(1, $retryAfter));
                self::jsonError('Terlalu banyak percobaan. Coba lagi dalam beberapa menit.', 429);
            }
        }

        if (!$row) {
            $ins = $pdo->prepare(
                'INSERT INTO login_rate_limits (rate_key, attempts, window_start, locked_until) VALUES (?, 1, ?, NULL)'
            );
            $ins->execute([$rateKey, $nowStr]);
            return;
        }

        $windowStart = new DateTimeImmutable((string) $row['window_start'], new DateTimeZone('UTC'));
        $elapsed = $now->getTimestamp() - $windowStart->getTimestamp();

        if ($elapsed >= $windowSeconds) {
            $upd = $pdo->prepare(
                'UPDATE login_rate_limits SET attempts = 1, window_start = ?, locked_until = NULL WHERE rate_key = ?'
            );
            $upd->execute([$nowStr, $rateKey]);
            return;
        }

        $attempts = (int) $row['attempts'] + 1;
        if ($attempts > $maxAttempts) {
            $lockUntilStr = $lockSeconds > 0
                ? $now->modify('+' . $lockSeconds . ' seconds')->format('Y-m-d H:i:s')
                : $windowStart->modify('+' . $windowSeconds . ' seconds')->format('Y-m-d H:i:s');
            $upd = $pdo->prepare('UPDATE login_rate_limits SET attempts = ?, locked_until = ? WHERE rate_key = ?');
            $upd->execute([$attempts, $lockUntilStr, $rateKey]);
            header('Retry-After: ' . max(1, $lockSeconds > 0 ? $lockSeconds : ($windowSeconds - $elapsed)));
            self::jsonError('Batas percobaan tercapai. Silakan tunggu sejenak.', 429);
        }

        $upd = $pdo->prepare('UPDATE login_rate_limits SET attempts = ? WHERE rate_key = ?');
        $upd->execute([$attempts, $rateKey]);
    }

    public static function clearRateLimit(PDO $pdo, string $bucket): void
    {
        $rateKey = hash('sha256', $bucket . '|' . self::getClientIp());
        $del = $pdo->prepare('DELETE FROM login_rate_limits WHERE rate_key = ?');
        $del->execute([$rateKey]);
    }

    public static function validatePasswordStrength(string $password): ?string
    {
        $len = mb_strlen($password, 'UTF-8');
        if ($len < 12) {
            return 'Kata sandi minimal 12 karakter untuk keamanan akun admin.';
        }
        if ($len > 128) {
            return 'Kata sandi maksimal 128 karakter.';
        }
        return null;
    }

    public static function jsonResponse(array $payload, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function jsonError(string $message, int $status = 400): never
    {
        self::jsonResponse(['ok' => false, 'error' => $message], $status);
    }
}
