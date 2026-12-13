<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
require_once __DIR__ . '/lib/Security.php';
require_once __DIR__ . '/lib/GuestHelper.php';

Security::startHardenedSession();
Security::requireMethod(['GET']);

try {
    $pdo = getDbConnection();
} catch (Throwable $e) {
    error_log('DB error in export.php: ' . $e->getMessage());
    http_response_code(500);
    exit('Database error');
}

if (!Security::isAuthenticated()) {
    http_response_code(401);
    exit('Unauthorized');
}
Security::checkRateLimit($pdo, 'api_export', 30, 60);

$settings = GuestHelper::getSettingsMap($pdo);
$baseUrl = GuestHelper::resolveBaseInvitationUrl($settings);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="daftar-undangan-erga-rifqi.csv"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, [
    'No',
    'Gender',
    'Sapaan',
    'Nama Tamu',
    'Nama Tambahan',
    'No. WhatsApp',
    'Status WA',
    'Link Undangan',
]);

$rows = $pdo->query(
    'SELECT source_no, name, gender, salutation, name_suffix, display_mode, phone_raw, phone_wa, wa_status
     FROM guests ORDER BY COALESCE(source_no, 999999) ASC, id ASC'
)->fetchAll();

$globalMode = (string) ($settings['invitation_display_mode'] ?? 'stacked');
foreach ($rows as $idx => $row) {
    $link = GuestHelper::buildInvitationUrl($baseUrl, $row, $globalMode);
    $no = $row['source_no'] !== null ? (string) $row['source_no'] : (string) ($idx + 1);
    fputcsv($out, [
        GuestHelper::sanitizeCsvCell($no),
        GuestHelper::sanitizeCsvCell((string) $row['gender']),
        GuestHelper::sanitizeCsvCell((string) $row['salutation']),
        GuestHelper::sanitizeCsvCell((string) $row['name']),
        GuestHelper::sanitizeCsvCell((string) $row['name_suffix']),
        GuestHelper::sanitizeCsvCell((string) ($row['phone_wa'] !== '' ? $row['phone_wa'] : $row['phone_raw'])),
        GuestHelper::sanitizeCsvCell((string) $row['wa_status']),
        GuestHelper::sanitizeCsvCell($link),
    ]);
}

fclose($out);
