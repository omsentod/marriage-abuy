<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
require_once __DIR__ . '/lib/Security.php';
require_once __DIR__ . '/lib/GuestImporter.php';

Security::sendSecurityHeaders(true);
Security::startHardenedSession();
Security::requireMethod(['POST']);

try {
    $pdo = getDbConnection();
} catch (Throwable $e) {
    error_log('DB error in import.php: ' . $e->getMessage());
    Security::jsonError('Koneksi database gagal.', 500);
}

Security::requireAuth();
Security::checkRateLimit($pdo, 'api_import', 20, 300);

$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

try {
    if (str_contains($contentType, 'application/json')) {
        $body = Security::readJsonBody(65536);
        Security::requireCsrf($body['csrf_token'] ?? null);
        $source = (string) ($body['source'] ?? '');
        $mode = (string) ($body['mode'] ?? 'skip');

        if ($source !== 'project_default') {
            Security::jsonError('Sumber impor tidak valid.', 400);
        }
        $projectRoot = realpath(dirname(__DIR__));
        $targetFile = $projectRoot !== false ? realpath($projectRoot . DIRECTORY_SEPARATOR . 'UNDANGAN RABI.xlsx') : false;
        if ($projectRoot === false || $targetFile === false || !str_starts_with($targetFile, $projectRoot . DIRECTORY_SEPARATOR)) {
            Security::jsonError('File bawaan UNDANGAN RABI.xlsx tidak ditemukan.', 404);
        }

        $result = GuestImporter::importFromFile($pdo, $targetFile, 'UNDANGAN RABI.xlsx', $mode);
        Security::jsonResponse(['ok' => true, 'result' => $result]);
    }

    // Multipart file upload
    Security::requireCsrf($_POST['csrf_token'] ?? null);
    $mode = (string) ($_POST['mode'] ?? 'skip');

    if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
        Security::jsonError('Pilih file .xlsx atau .csv untuk diimpor.', 422);
    }

    $upload = $_FILES['file'];
    $errCode = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode !== UPLOAD_ERR_OK) {
        Security::jsonError('Gagal mengunggah file (kode error: ' . $errCode . ').', 400);
    }

    $tmpName = (string) ($upload['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        Security::jsonError('File unggahan tidak valid.', 400);
    }

    $originalName = basename((string) ($upload['name'] ?? 'import.xlsx'));
    $result = GuestImporter::importFromFile($pdo, $tmpName, $originalName, $mode);

    Security::jsonResponse(['ok' => true, 'result' => $result]);
} catch (InvalidArgumentException | RuntimeException $e) {
    Security::jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('Import error: ' . $e->getMessage());
    Security::jsonError('Terjadi kesalahan saat mengimpor data.', 500);
}
