<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
require_once __DIR__ . '/lib/Security.php';
require_once __DIR__ . '/lib/GuestHelper.php';

Security::sendSecurityHeaders(true);
Security::startHardenedSession();
$method = Security::requireMethod(['GET', 'POST']);

try {
    $pdo = getDbConnection();
} catch (Throwable $e) {
    error_log('DB error in settings.php: ' . $e->getMessage());
    Security::jsonError('Koneksi database gagal.', 500);
}

Security::requireAuth();
Security::checkRateLimit($pdo, 'api_settings', 120, 60);

if ($method === 'GET') {
    $settings = GuestHelper::getSettingsMap($pdo);
    Security::jsonResponse([
        'ok' => true,
        'settings' => $settings,
        'resolved_base_url' => GuestHelper::resolveBaseInvitationUrl($settings),
    ]);
}

$body = Security::readJsonBody(65536);
Security::requireCsrf($body['csrf_token'] ?? null);

$allowedKeys = [
    'base_invitation_url',
    'wa_mode',
    'invitation_display_mode',
    'default_male_salutation',
    'default_female_salutation',
    'default_couple_salutation',
    'default_neutral_salutation',
    'wa_message_template',
];

$updates = [];
foreach ($allowedKeys as $key) {
    if (!array_key_exists($key, $body)) {
        continue;
    }
    $val = trim((string) $body[$key]);
    if ($key === 'base_invitation_url' && $val !== '') {
        $parsed = parse_url($val);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || empty($parsed['host'])) {
            Security::jsonError('Base URL undangan harus berupa URL http:// atau https:// yang valid.', 422);
        }
        $val = mb_substr($val, 0, 255, 'UTF-8');
    } elseif ($key === 'wa_mode') {
        if (!in_array($val, ['web', 'wa_me'], true)) {
            Security::jsonError('Mode WhatsApp tidak valid.', 422);
        }
    } elseif ($key === 'invitation_display_mode') {
        if (!in_array($val, ['stacked', 'inline'], true)) {
            Security::jsonError('Mode tampilan undangan tidak valid.', 422);
        }
    } elseif ($key === 'wa_message_template') {
        if ($val === '' || mb_strlen($val, 'UTF-8') > 2000) {
            Security::jsonError('Template pesan WA wajib diisi (maks 2000 karakter).', 422);
        }
    } else {
        if ($val === '' || mb_strlen($val, 'UTF-8') > 80) {
            Security::jsonError('Default sapaan wajib diisi (maks 80 karakter).', 422);
        }
    }
    $updates[$key] = $val;
}

if ($updates === []) {
    Security::jsonError('Tidak ada pengaturan yang diubah.', 422);
}

$stmt = $pdo->prepare(
    'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
);

$pdo->beginTransaction();
try {
    foreach ($updates as $k => $v) {
        $stmt->execute([$k, $v]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Settings update error: ' . $e->getMessage());
    Security::jsonError('Gagal menyimpan pengaturan.', 500);
}

$settings = GuestHelper::getSettingsMap($pdo);
Security::jsonResponse([
    'ok' => true,
    'settings' => $settings,
    'resolved_base_url' => GuestHelper::resolveBaseInvitationUrl($settings),
]);
