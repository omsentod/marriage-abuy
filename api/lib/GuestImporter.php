<?php
declare(strict_types=1);

require_once __DIR__ . '/GuestHelper.php';
require_once __DIR__ . '/XlsxReader.php';

/**
 * Imports parsed guest spreadsheet rows into MySQL within a transaction.
 */
final class GuestImporter
{
    public static function importFromFile(
        PDO $pdo,
        string $filePath,
        string $displayFilename,
        string $mode = 'skip'
    ): array {
        if (!in_array($mode, ['skip', 'update', 'replace'], true)) {
            throw new InvalidArgumentException('Mode impor tidak valid.');
        }

        $parsedRows = XlsxReader::parseGuestFile($filePath, $displayFilename);
        if ($parsedRows === []) {
            throw new RuntimeException('Tidak ada baris tamu yang valid ditemukan di dalam file.');
        }

        $settings = GuestHelper::getSettingsMap($pdo);
        $inserted = 0;
        $updated = 0;
        $skipped = 0;

        $pdo->beginTransaction();
        try {
            if ($mode === 'replace') {
                $pdo->exec('DELETE FROM guests');
            }

            $existingByComposite = [];
            $existingByName = [];
            if ($mode !== 'replace') {
                $stmt = $pdo->query(
                    'SELECT id, source_no, name, phone_raw, phone_wa, gender, salutation, name_suffix, category FROM guests'
                );
                foreach ($stmt->fetchAll() as $existing) {
                    $nameKey = mb_strtolower(trim((string) $existing['name']), 'UTF-8');
                    $srcNo = $existing['source_no'] !== null ? (string) $existing['source_no'] : '';
                    if ($srcNo !== '' && $nameKey !== '') {
                        $existingByComposite[$srcNo . '|' . $nameKey] = $existing;
                    }
                    if ($nameKey !== '' && !isset($existingByName[$nameKey])) {
                        $existingByName[$nameKey] = $existing;
                    }
                }
            }

            $insertStmt = $pdo->prepare(
                'INSERT INTO guests (source_no, name, gender, salutation, name_suffix, display_mode, phone_raw, phone_wa, category)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $updateStmt = $pdo->prepare(
                'UPDATE guests SET source_no = COALESCE(?, source_no), phone_raw = ?, phone_wa = ?, gender = ?, salutation = ?, name_suffix = ?, category = ? WHERE id = ?'
            );

            foreach ($parsedRows as $row) {
                $name = $row['name'];
                $nameKey = mb_strtolower($name, 'UTF-8');
                $srcKey = $row['source_no'] !== null ? ((string) $row['source_no'] . '|' . $nameKey) : '';

                $phoneRaw = (string) ($row['phone_raw'] ?? '');
                $phoneWa = GuestHelper::normalizePhoneWA($phoneRaw);

                $detected = GuestHelper::detectGenderAndSalutation($name, $settings);
                $gender = $detected['gender'];
                if (!empty($row['gender'])) {
                    $g = strtolower((string) $row['gender']);
                    if (in_array($g, GuestHelper::VALID_GENDERS, true)) {
                        $gender = $g;
                    } elseif (in_array($g, ['l', 'laki-laki', 'pria'], true)) {
                        $gender = 'male';
                    } elseif (in_array($g, ['p', 'perempuan', 'wanita'], true)) {
                        $gender = 'female';
                    } elseif (in_array($g, ['pasangan', 'pair'], true)) {
                        $gender = 'couple';
                    }
                }

                $salutation = !empty($row['salutation'])
                    ? mb_substr((string) $row['salutation'], 0, 80, 'UTF-8')
                    : GuestHelper::defaultSalutationForGender($gender, $settings);
                $nameSuffix = mb_substr((string) ($row['name_suffix'] ?? ''), 0, 120, 'UTF-8');
                $category = mb_substr((string) ($row['category'] ?? ''), 0, 80, 'UTF-8');

                $matched = null;
                if ($mode !== 'replace') {
                    if ($srcKey !== '' && isset($existingByComposite[$srcKey])) {
                        $matched = $existingByComposite[$srcKey];
                    } elseif ($row['source_no'] === null && isset($existingByName[$nameKey])) {
                        $matched = $existingByName[$nameKey];
                    }
                }

                if ($matched !== null) {
                    if ($mode === 'skip') {
                        $skipped++;
                        continue;
                    }
                    $newPhoneRaw = $phoneRaw !== '' ? $phoneRaw : (string) $matched['phone_raw'];
                    $newPhoneWa = $phoneWa !== '' ? $phoneWa : (string) $matched['phone_wa'];
                    $newGender = !empty($row['gender']) ? $gender : (string) $matched['gender'];
                    $newSalutation = !empty($row['salutation']) ? $salutation : (string) $matched['salutation'];
                    $newSuffix = $nameSuffix !== '' ? $nameSuffix : (string) $matched['name_suffix'];
                    $newCat = $category !== '' ? $category : (string) $matched['category'];

                    $updateStmt->execute([
                        $row['source_no'],
                        $newPhoneRaw,
                        $newPhoneWa,
                        $newGender,
                        $newSalutation,
                        $newSuffix,
                        $newCat,
                        (int) $matched['id'],
                    ]);
                    $updated++;
                    continue;
                }

                $insertStmt->execute([
                    $row['source_no'],
                    $name,
                    $gender,
                    $salutation,
                    $nameSuffix,
                    'default',
                    $phoneRaw,
                    $phoneWa,
                    $category,
                ]);
                $inserted++;
            }

            $logStmt = $pdo->prepare(
                'INSERT INTO import_logs (filename, import_mode, total_rows, inserted_rows, updated_rows, skipped_rows)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $logStmt->execute([
                mb_substr(basename($displayFilename), 0, 180, 'UTF-8'),
                $mode,
                count($parsedRows),
                $inserted,
                $updated,
                $skipped,
            ]);

            $pdo->commit();

            return [
                'total_rows' => count($parsedRows),
                'inserted_rows' => $inserted,
                'updated_rows' => $updated,
                'skipped_rows' => $skipped,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
