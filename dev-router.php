<?php
declare(strict_types=1);

// Local development router for PHP built-in server (`php -S 127.0.0.1:8080 dev-router.php`).
// Mimics .htaccess routing and sensitive path blocks during local testing.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit('Forbidden');
}

$rawPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$uriPath = rawurldecode($rawPath);

$blockedPrefixes = ['/config/', '/database/', '/.agents/', '/.git/', '/.github/', '/api/lib/'];
foreach ($blockedPrefixes as $prefix) {
    if (str_starts_with($uriPath, $prefix) || str_starts_with($rawPath, $prefix)) {
        http_response_code(403);
        exit('Forbidden');
    }
}

$blockedExact = ['/.env', '/.env.example', '/.htaccess', '/UNDANGAN RABI.xlsx', '/skills-lock.json', '/dev-router.php'];
if (in_array($uriPath, $blockedExact, true) || str_ends_with(strtolower($uriPath), '.sql')) {
    http_response_code(403);
    exit('Forbidden');
}

if ($uriPath === '/' || $uriPath === '/index.html' || $uriPath === '/java-13' || $uriPath === '/java-13/') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/java-13/index.html');
    return true;
}

if ($uriPath === '/save-the-date.ics' || $uriPath === '/java-13/save-the-date.ics') {
    header('Content-Type: text/calendar; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    readfile(__DIR__ . '/java-13/save-the-date.ics');
    return true;
}

if ($uriPath === '/dashboard') {
    $rawQuery = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
    $safeQuery = str_replace(["\r", "\n"], '', $rawQuery);
    header('Location: /dashboard/' . ($safeQuery !== '' ? '?' . $safeQuery : ''), true, 302);
    return true;
}

if ($uriPath === '/dashboard/') {
    require __DIR__ . '/dashboard/index.php';
    return true;
}

return false;
