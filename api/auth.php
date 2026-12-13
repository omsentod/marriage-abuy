<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
require_once __DIR__ . '/lib/Security.php';

Security::sendSecurityHeaders(true);
Security::startHardenedSession();
$method = Security::requireMethod(['GET', 'POST']);

try {
    $pdo = getDbConnection();
} catch (Throwable $e) {
    error_log('DB connection error in auth.php: ' . $e->getMessage());
    Security::jsonError('Koneksi database gagal. Periksa konfigurasi MAMP/MySQL.', 500);
}

$action = (string) ($_GET['action'] ?? 'status');

if ($method === 'GET') {
    if ($action !== 'status') {
        Security::jsonError('Aksi tidak dikenal.', 400);
    }
    $count = (int) $pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    Security::jsonResponse([
        'ok' => true,
        'initialized' => $count > 0,
        'authenticated' => Security::isAuthenticated(),
        'username' => Security::isAuthenticated() ? (string) $_SESSION['admin_username'] : null,
        'csrfToken' => Security::getCsrfToken(),
    ]);
}

// POST endpoints
$body = Security::readJsonBody(32768);
Security::requireCsrf($body['csrf_token'] ?? null);

if ($action === 'setup') {
    Security::checkRateLimit($pdo, 'auth_setup', 10, 900, 900);
    $count = (int) $pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    if ($count > 0) {
        Security::jsonError('Akun admin sudah terdaftar. Silakan login.', 409);
    }

    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username)) {
        Security::jsonError('Username harus 3–32 karakter (huruf, angka, titik, garis bawah, atau hubung).', 422);
    }
    $pwErr = Security::validatePasswordStrength($password);
    if ($pwErr !== null) {
        Security::jsonError($pwErr, 422);
    }

    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $hash = password_hash($password, $algo);

    $stmt = $pdo->prepare('INSERT INTO admin_users (username, password_hash, last_login_at) VALUES (?, ?, NOW())');
    $stmt->execute([$username, $hash]);
    $userId = (int) $pdo->lastInsertId();

    session_regenerate_id(true);
    $_SESSION['admin_user_id'] = $userId;
    $_SESSION['admin_username'] = $username;
    $_SESSION['last_activity'] = time();
    $csrf = Security::rotateCsrfToken();

    Security::jsonResponse([
        'ok' => true,
        'authenticated' => true,
        'username' => $username,
        'csrfToken' => $csrf,
    ], 201);
}

if ($action === 'login') {
    Security::checkRateLimit($pdo, 'auth_login', 5, 900, 900);

    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');

    if ($username === '' || $password === '') {
        Security::jsonError('Username dan kata sandi wajib diisi.', 422);
    }

    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        Security::jsonError('Username atau kata sandi salah.', 401);
    }

    Security::clearRateLimit($pdo, 'auth_login');

    $upd = $pdo->prepare('UPDATE admin_users SET last_login_at = NOW() WHERE id = ?');
    $upd->execute([(int) $user['id']]);

    session_regenerate_id(true);
    $_SESSION['admin_user_id'] = (int) $user['id'];
    $_SESSION['admin_username'] = (string) $user['username'];
    $_SESSION['last_activity'] = time();
    $csrf = Security::rotateCsrfToken();

    Security::jsonResponse([
        'ok' => true,
        'authenticated' => true,
        'username' => (string) $user['username'],
        'csrfToken' => $csrf,
    ]);
}

if ($action === 'logout') {
    Security::destroySession();
    Security::startHardenedSession();
    Security::jsonResponse([
        'ok' => true,
        'authenticated' => false,
        'csrfToken' => Security::getCsrfToken(),
    ]);
}

Security::jsonError('Aksi autentikasi tidak dikenal.', 400);
