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
    error_log('DB error in guests.php: ' . $e->getMessage());
    Security::jsonError('Koneksi database bermasalah.', 500);
}

Security::requireAuth();
Security::checkRateLimit($pdo, 'api_guests', 240, 60);

$settings = GuestHelper::getSettingsMap($pdo);
$baseUrl = GuestHelper::resolveBaseInvitationUrl($settings);

if ($method === 'GET') {
    $search = trim((string) ($_GET['search'] ?? ''));
    $filter = (string) ($_GET['filter'] ?? 'all');
    $gender = (string) ($_GET['gender'] ?? 'all');

    $where = [];
    $params = [];

    if ($search !== '') {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $like = '%' . $escaped . '%';
        $where[] = '(name LIKE ? OR salutation LIKE ? OR name_suffix LIKE ? OR phone_raw LIKE ? OR phone_wa LIKE ? OR category LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }

    match ($filter) {
        'needs_gender' => $where[] = "gender = 'neutral'",
        'has_wa' => $where[] = "phone_wa <> ''",
        'no_wa' => $where[] = "phone_wa = ''",
        'sent' => $where[] = "wa_status = 'sent'",
        'pending' => $where[] = "wa_status <> 'sent'",
        default => null,
    };

    if (in_array($gender, GuestHelper::VALID_GENDERS, true)) {
        $where[] = 'gender = ?';
        $params[] = $gender;
    }

    $sql = 'SELECT id, source_no, name, gender, salutation, name_suffix, display_mode, phone_raw, phone_wa, category, wa_status, wa_sent_at, notes, created_at, updated_at FROM guests';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY COALESCE(source_no, 999999) ASC, id ASC LIMIT 1500';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $guests = [];
    foreach ($rows as $row) {
        $guests[] = GuestHelper::enrichGuestRow($row, $settings, $baseUrl);
    }

    $statsRow = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN phone_wa <> '' THEN 1 ELSE 0 END) AS has_wa,
            SUM(CASE WHEN phone_wa = '' THEN 1 ELSE 0 END) AS no_wa,
            SUM(CASE WHEN wa_status = 'sent' THEN 1 ELSE 0 END) AS sent,
            SUM(CASE WHEN wa_status <> 'sent' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) AS male,
            SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) AS female,
            SUM(CASE WHEN gender = 'couple' THEN 1 ELSE 0 END) AS couple,
            SUM(CASE WHEN gender = 'neutral' THEN 1 ELSE 0 END) AS neutral
        FROM guests"
    )->fetch() ?: [];

    $stats = [
        'total' => (int) ($statsRow['total'] ?? 0),
        'has_wa' => (int) ($statsRow['has_wa'] ?? 0),
        'no_wa' => (int) ($statsRow['no_wa'] ?? 0),
        'sent' => (int) ($statsRow['sent'] ?? 0),
        'pending' => (int) ($statsRow['pending'] ?? 0),
        'male' => (int) ($statsRow['male'] ?? 0),
        'female' => (int) ($statsRow['female'] ?? 0),
        'couple' => (int) ($statsRow['couple'] ?? 0),
        'neutral' => (int) ($statsRow['neutral'] ?? 0),
    ];

    $recentImports = $pdo->query(
        'SELECT id, filename, import_mode, total_rows, inserted_rows, updated_rows, skipped_rows, imported_at
         FROM import_logs ORDER BY id DESC LIMIT 5'
    )->fetchAll();

    Security::jsonResponse([
        'ok' => true,
        'guests' => $guests,
        'stats' => $stats,
        'recent_imports' => $recentImports,
        'settings' => $settings,
        'resolved_base_url' => $baseUrl,
    ]);
}

// POST mutations
$body = Security::readJsonBody(262144);
Security::requireCsrf($body['csrf_token'] ?? null);
$action = (string) ($_GET['action'] ?? ($body['action'] ?? ''));

if ($action === 'create') {
    $name = trim((string) ($body['name'] ?? ''));
    if ($name === '' || mb_strlen($name, 'UTF-8') > 160) {
        Security::jsonError('Nama tamu wajib diisi (maksimal 160 karakter).', 422);
    }

    $genderInput = (string) ($body['gender'] ?? 'auto');
    if ($genderInput === 'auto') {
        $detected = GuestHelper::detectGenderAndSalutation($name, $settings);
        $gender = $detected['gender'];
        $defaultSal = $detected['salutation'];
    } elseif (in_array($genderInput, GuestHelper::VALID_GENDERS, true)) {
        $gender = $genderInput;
        $defaultSal = GuestHelper::defaultSalutationForGender($gender, $settings);
    } else {
        Security::jsonError('Pilihan gender tidak valid.', 422);
    }

    $salutation = trim((string) ($body['salutation'] ?? ''));
    if ($salutation === '') {
        $salutation = $defaultSal;
    }
    $salutation = mb_substr($salutation, 0, 80, 'UTF-8');

    $nameSuffix = mb_substr(trim((string) ($body['name_suffix'] ?? '')), 0, 120, 'UTF-8');
    $displayMode = (string) ($body['display_mode'] ?? 'default');
    if (!in_array($displayMode, GuestHelper::VALID_DISPLAY_MODES, true)) {
        $displayMode = 'default';
    }

    $phoneRaw = mb_substr(trim((string) ($body['phone_raw'] ?? '')), 0, 64, 'UTF-8');
    $phoneWa = GuestHelper::normalizePhoneWA($phoneRaw);
    if ($phoneRaw !== '' && $phoneRaw !== '-' && $phoneWa === '') {
        Security::jsonError('Format No. HP/WhatsApp tidak valid. Gunakan minimal 8 digit angka (contoh: 081234567890).', 422);
    }

    $category = mb_substr(trim((string) ($body['category'] ?? '')), 0, 80, 'UTF-8');
    $notes = mb_substr(trim((string) ($body['notes'] ?? '')), 0, 255, 'UTF-8');

    $nextNo = (int) $pdo->query('SELECT COALESCE(MAX(source_no), 0) + 1 FROM guests')->fetchColumn();

    $stmt = $pdo->prepare(
        'INSERT INTO guests (source_no, name, gender, salutation, name_suffix, display_mode, phone_raw, phone_wa, category, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$nextNo, $name, $gender, $salutation, $nameSuffix, $displayMode, $phoneRaw, $phoneWa, $category, $notes]);
    $id = (int) $pdo->lastInsertId();

    $fetch = $pdo->prepare('SELECT * FROM guests WHERE id = ?');
    $fetch->execute([$id]);
    $guest = GuestHelper::enrichGuestRow($fetch->fetch(), $settings, $baseUrl);

    Security::jsonResponse(['ok' => true, 'guest' => $guest], 201);
}

if ($action === 'update') {
    $id = (int) ($body['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonError('ID tamu tidak valid.', 422);
    }

    $fetch = $pdo->prepare('SELECT * FROM guests WHERE id = ?');
    $fetch->execute([$id]);
    $current = $fetch->fetch();
    if (!$current) {
        Security::jsonError('Data tamu tidak ditemukan.', 404);
    }

    $name = array_key_exists('name', $body) ? trim((string) $body['name']) : (string) $current['name'];
    if ($name === '' || mb_strlen($name, 'UTF-8') > 160) {
        Security::jsonError('Nama tamu wajib diisi (maksimal 160 karakter).', 422);
    }

    $gender = (string) $current['gender'];
    if (array_key_exists('gender', $body)) {
        $g = (string) $body['gender'];
        if (!in_array($g, GuestHelper::VALID_GENDERS, true)) {
            Security::jsonError('Gender tidak valid.', 422);
        }
        $gender = $g;
    }

    $salutation = (string) $current['salutation'];
    if (array_key_exists('salutation', $body)) {
        $salutation = mb_substr(trim((string) $body['salutation']), 0, 80, 'UTF-8');
        if ($salutation === '') {
            $salutation = GuestHelper::defaultSalutationForGender($gender, $settings);
        }
    } elseif (!empty($body['auto_salutation'])) {
        $salutation = GuestHelper::defaultSalutationForGender($gender, $settings);
    }

    $nameSuffix = array_key_exists('name_suffix', $body)
        ? mb_substr(trim((string) $body['name_suffix']), 0, 120, 'UTF-8')
        : (string) $current['name_suffix'];

    $displayMode = array_key_exists('display_mode', $body) && in_array((string) $body['display_mode'], GuestHelper::VALID_DISPLAY_MODES, true)
        ? (string) $body['display_mode']
        : (string) $current['display_mode'];

    $phoneRaw = array_key_exists('phone_raw', $body)
        ? mb_substr(trim((string) $body['phone_raw']), 0, 64, 'UTF-8')
        : (string) $current['phone_raw'];
    $phoneWa = GuestHelper::normalizePhoneWA($phoneRaw);
    if ($phoneRaw !== '' && $phoneRaw !== '-' && $phoneWa === '') {
        Security::jsonError('Format No. HP/WhatsApp tidak valid. Gunakan minimal 8 digit angka (contoh: 081234567890).', 422);
    }
    if ($phoneRaw === '-') {
        $phoneRaw = '';
    }

    $category = array_key_exists('category', $body)
        ? mb_substr(trim((string) $body['category']), 0, 80, 'UTF-8')
        : (string) $current['category'];

    $notes = array_key_exists('notes', $body)
        ? mb_substr(trim((string) $body['notes']), 0, 255, 'UTF-8')
        : (string) $current['notes'];

    $waStatus = (string) $current['wa_status'];
    $waSentAt = $current['wa_sent_at'];
    if (array_key_exists('wa_status', $body) && in_array((string) $body['wa_status'], GuestHelper::VALID_WA_STATUS, true)) {
        $waStatus = (string) $body['wa_status'];
        $waSentAt = $waStatus === 'sent' ? date('Y-m-d H:i:s') : null;
    }

    $upd = $pdo->prepare(
        'UPDATE guests
         SET name = ?, gender = ?, salutation = ?, name_suffix = ?, display_mode = ?, phone_raw = ?, phone_wa = ?, category = ?, notes = ?, wa_status = ?, wa_sent_at = ?
         WHERE id = ?'
    );
    $upd->execute([$name, $gender, $salutation, $nameSuffix, $displayMode, $phoneRaw, $phoneWa, $category, $notes, $waStatus, $waSentAt, $id]);

    $fetch->execute([$id]);
    $guest = GuestHelper::enrichGuestRow($fetch->fetch(), $settings, $baseUrl);

    Security::jsonResponse(['ok' => true, 'guest' => $guest]);
}

if ($action === 'mark_wa') {
    $id = (int) ($body['id'] ?? 0);
    $status = (string) ($body['wa_status'] ?? 'sent');
    if ($id <= 0 || !in_array($status, GuestHelper::VALID_WA_STATUS, true)) {
        Security::jsonError('Parameter status WhatsApp tidak valid.', 422);
    }
    $sentAt = $status === 'sent' ? date('Y-m-d H:i:s') : null;
    $upd = $pdo->prepare('UPDATE guests SET wa_status = ?, wa_sent_at = ? WHERE id = ?');
    $upd->execute([$status, $sentAt, $id]);

    $fetch = $pdo->prepare('SELECT * FROM guests WHERE id = ?');
    $fetch->execute([$id]);
    $row = $fetch->fetch();
    if (!$row) {
        Security::jsonError('Tamu tidak ditemukan.', 404);
    }
    Security::jsonResponse(['ok' => true, 'guest' => GuestHelper::enrichGuestRow($row, $settings, $baseUrl)]);
}

if ($action === 'bulk_update') {
    $rawIds = $body['ids'] ?? [];
    if (!is_array($rawIds) || $rawIds === [] || count($rawIds) > 500) {
        Security::jsonError('Pilih minimal 1 hingga 500 tamu.', 422);
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn ($v) => $v > 0)));
    if ($ids === []) {
        Security::jsonError('ID tamu tidak valid.', 422);
    }

    $operation = (string) ($body['operation'] ?? '');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    if ($operation === 'set_gender') {
        $gender = (string) ($body['gender'] ?? '');
        if (!in_array($gender, GuestHelper::VALID_GENDERS, true)) {
            Security::jsonError('Gender tidak valid.', 422);
        }
        $salutation = GuestHelper::defaultSalutationForGender($gender, $settings);
        $stmt = $pdo->prepare("UPDATE guests SET gender = ?, salutation = ? WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$gender, $salutation], $ids));
    } elseif ($operation === 'set_salutation') {
        $salutation = mb_substr(trim((string) ($body['salutation'] ?? '')), 0, 80, 'UTF-8');
        if ($salutation === '') {
            Security::jsonError('Panggilan tidak boleh kosong.', 422);
        }
        $stmt = $pdo->prepare("UPDATE guests SET salutation = ? WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$salutation], $ids));
    } elseif ($operation === 'set_wa_status') {
        $status = (string) ($body['wa_status'] ?? '');
        if (!in_array($status, GuestHelper::VALID_WA_STATUS, true)) {
            Security::jsonError('Status WA tidak valid.', 422);
        }
        $sentAt = $status === 'sent' ? date('Y-m-d H:i:s') : null;
        $stmt = $pdo->prepare("UPDATE guests SET wa_status = ?, wa_sent_at = ? WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$status, $sentAt], $ids));
    } elseif ($operation === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM guests WHERE id IN ($placeholders)");
        $stmt->execute($ids);
    } else {
        Security::jsonError('Operasi massal tidak dikenal.', 422);
    }

    Security::jsonResponse(['ok' => true, 'affected' => count($ids)]);
}

if ($action === 'delete') {
    $id = (int) ($body['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonError('ID tamu tidak valid.', 422);
    }
    $del = $pdo->prepare('DELETE FROM guests WHERE id = ?');
    $del->execute([$id]);
    Security::jsonResponse(['ok' => true, 'deleted' => $del->rowCount()]);
}

Security::jsonError('Aksi tidak dikenal.', 400);
