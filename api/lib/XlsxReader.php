<?php
declare(strict_types=1);

/**
 * Hardened XLSX & CSV reader with strict ZIP entry allowlist, size limits, and XXE protection.
 */
final class XlsxReader
{
    private const MAX_FILE_BYTES = 5242880;        // 5 MB compressed upload limit
    private const MAX_XML_ENTRY_BYTES = 10485760;  // 10 MB uncompressed XML limit (zip-bomb guard)
    private const MAX_ZIP_ENTRIES = 200;

    /**
     * Parses either .xlsx or .csv file into normalized guest rows:
     * [['source_no' => int|null, 'name' => string, 'phone_raw' => string, 'gender' => string|null, 'salutation' => string|null, 'name_suffix' => string|null, 'category' => string|null], ...]
     */
    public static function parseGuestFile(string $filePath, string $originalFilename): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('File impor tidak ditemukan atau tidak dapat dibaca.');
        }

        $size = filesize($filePath);
        if ($size === false || $size <= 0 || $size > self::MAX_FILE_BYTES) {
            throw new RuntimeException('Ukuran file harus antara 1 byte hingga 5 MB.');
        }

        $ext = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv'], true)) {
            throw new RuntimeException('Format file harus .xlsx atau .csv.');
        }

        if ($ext === 'csv') {
            $rawRows = self::readCsvRows($filePath);
        } else {
            self::assertZipMagicBytes($filePath);
            $rawRows = self::readXlsxSheet1Rows($filePath);
        }

        return self::normalizeGuestRows($rawRows);
    }

    private static function assertZipMagicBytes(string $filePath): void
    {
        $fh = fopen($filePath, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Gagal memeriksa header file XLSX.');
        }
        $magic = fread($fh, 4);
        fclose($fh);

        if ($magic !== "PK\x03\x04") {
            throw new RuntimeException('Isi file bukan arsip XLSX yang valid.');
        }
    }

    private static function readZipEntrySafe(ZipArchive $zip, string $entryName): ?string
    {
        if (str_contains($entryName, '..') || str_starts_with($entryName, '/') || str_contains($entryName, '\\')) {
            throw new RuntimeException('Path entri arsip tidak valid.');
        }

        $idx = $zip->locateName($entryName);
        if ($idx === false) {
            return null;
        }

        $stat = $zip->statIndex($idx);
        if (!is_array($stat) || (int) ($stat['size'] ?? 0) > self::MAX_XML_ENTRY_BYTES) {
            throw new RuntimeException('Entri XML di dalam file XLSX terlalu besar.');
        }

        $contents = $zip->getFromIndex($idx);
        return $contents === false ? null : $contents;
    }

    private static function loadXmlSafely(string $xml): DOMDocument
    {
        // Reject DOCTYPE / ENTITY declarations outright to prevent XXE / billion-laughs attacks
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new RuntimeException('XML tidak aman (DOCTYPE/ENTITY ditolak).');
        }

        $hasExtLoader = function_exists('libxml_set_external_entity_loader');
        if ($hasExtLoader) {
            libxml_set_external_entity_loader(static fn () => null);
        }

        $prevErrors = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument();
            $dom->resolveExternals = false;
            $dom->substituteEntities = false;
            $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
            if (!$ok) {
                throw new RuntimeException('Gagal mem-parsing XML di dalam file XLSX.');
            }
            return $dom;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
            if ($hasExtLoader) {
                libxml_set_external_entity_loader(null);
            }
        }
    }

    private static function readXlsxSheet1Rows(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Gagal membuka arsip XLSX.');
        }

        try {
            if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new RuntimeException('Terlalu banyak entri di dalam file XLSX.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
                    throw new RuntimeException('Struktur arsip XLSX tidak valid.');
                }
            }

            $sharedStrings = [];
            $ssXml = self::readZipEntrySafe($zip, 'xl/sharedStrings.xml');
            if ($ssXml !== null) {
                $ssDom = self::loadXmlSafely($ssXml);
                $xpath = new DOMXPath($ssDom);
                $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($xpath->query('//s:si') ?: [] as $siNode) {
                    $buf = '';
                    foreach ($xpath->query('.//s:t', $siNode) ?: [] as $tNode) {
                        $buf .= $tNode->textContent;
                    }
                    $sharedStrings[] = $buf;
                }
            }

            // Pick sheet1.xml first (or first worksheet found)
            $sheetXml = self::readZipEntrySafe($zip, 'xl/worksheets/sheet1.xml');
            if ($sheetXml === null) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = (string) $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $entry)) {
                        $sheetXml = self::readZipEntrySafe($zip, $entry);
                        break;
                    }
                }
            }
            if ($sheetXml === null) {
                throw new RuntimeException('Worksheet tidak ditemukan di dalam file XLSX.');
            }

            $sheetDom = self::loadXmlSafely($sheetXml);
            $xpath = new DOMXPath($sheetDom);
            $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            $rows = [];
            foreach ($xpath->query('//s:sheetData/s:row') ?: [] as $rowNode) {
                $rowCells = [];
                foreach ($xpath->query('./s:c', $rowNode) ?: [] as $cellNode) {
                    if (!$cellNode instanceof DOMElement) {
                        continue;
                    }
                    $ref = $cellNode->getAttribute('r');
                    $colIdx = self::columnLettersToIndex($ref);
                    $type = $cellNode->getAttribute('t');
                    $val = '';

                    if ($type === 'inlineStr') {
                        foreach ($xpath->query('.//s:t', $cellNode) ?: [] as $tNode) {
                            $val .= $tNode->textContent;
                        }
                    } else {
                        $vNodes = $xpath->query('./s:v', $cellNode);
                        $rawV = ($vNodes && $vNodes->length > 0) ? $vNodes->item(0)->textContent : '';
                        if ($type === 's' && $rawV !== '' && isset($sharedStrings[(int) $rawV])) {
                            $val = $sharedStrings[(int) $rawV];
                        } else {
                            $val = $rawV;
                        }
                    }
                    $rowCells[$colIdx] = trim($val);
                }
                if ($rowCells !== []) {
                    ksort($rowCells);
                    $maxIdx = max(array_keys($rowCells));
                    $dense = [];
                    for ($c = 0; $c <= $maxIdx; $c++) {
                        $dense[] = $rowCells[$c] ?? '';
                    }
                    $rows[] = $dense;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private static function columnLettersToIndex(string $cellRef): int
    {
        if (!preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }

    private static function readCsvRows(string $filePath): array
    {
        $fh = fopen($filePath, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Gagal membuka file CSV.');
        }

        $rows = [];
        try {
            // Skip UTF-8 BOM if present
            $bom = fread($fh, 3);
            if ($bom !== "\xEF\xBB\xBF") {
                rewind($fh);
            }
            $firstLine = fgets($fh);
            if ($firstLine === false) {
                return [];
            }
            $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';
            rewind($fh);
            if ($bom === "\xEF\xBB\xBF") {
                fseek($fh, 3);
            }

            while (($data = fgetcsv($fh, 8192, $delimiter, '"', '\\')) !== false) {
                if (count($data) === 1 && trim((string) $data[0]) === '') {
                    continue;
                }
                $rows[] = array_map(static fn ($v) => trim((string) $v), $data);
            }
        } finally {
            fclose($fh);
        }

        return $rows;
    }

    private static function normalizeGuestRows(array $rawRows): array
    {
        if ($rawRows === []) {
            return [];
        }

        $header = array_map(static fn ($v) => mb_strtolower(trim((string) $v), 'UTF-8'), $rawRows[0]);
        $hasHeader = false;
        $colMap = [
            'no' => 0,
            'name' => 1,
            'phone' => 2,
            'gender' => null,
            'salutation' => null,
            'name_suffix' => null,
            'category' => null,
        ];

        foreach ($header as $idx => $label) {
            if (preg_match('/^(no|nomor|#)$/u', $label)) {
                $colMap['no'] = $idx;
                $hasHeader = true;
            } elseif (str_contains($label, 'nama tamu') || $label === 'nama' || str_contains($label, 'name')) {
                if (str_contains($label, 'tambahan') || str_contains($label, 'suffix')) {
                    $colMap['name_suffix'] = $idx;
                } else {
                    $colMap['name'] = $idx;
                    $hasHeader = true;
                }
            } elseif (str_contains($label, 'whatsapp') || str_contains($label, 'kontak') || str_contains($label, 'hp') || str_contains($label, 'telp') || str_contains($label, 'phone')) {
                $colMap['phone'] = $idx;
                $hasHeader = true;
            } elseif (str_contains($label, 'gender') || str_contains($label, 'kelamin')) {
                $colMap['gender'] = $idx;
                $hasHeader = true;
            } elseif (str_contains($label, 'sapaan') || str_contains($label, 'panggilan') || str_contains($label, 'salutation')) {
                $colMap['salutation'] = $idx;
                $hasHeader = true;
            } elseif (str_contains($label, 'kategori') || str_contains($label, 'category') || str_contains($label, 'grup')) {
                $colMap['category'] = $idx;
                $hasHeader = true;
            }
        }

        $startIdx = $hasHeader ? 1 : 0;
        $results = [];

        for ($i = $startIdx; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            $name = trim((string) ($row[$colMap['name']] ?? ''));
            if ($name === '') {
                continue;
            }
            $rawNo = trim((string) ($row[$colMap['no']] ?? ''));
            $sourceNo = ctype_digit($rawNo) ? (int) $rawNo : null;
            $phoneRaw = trim((string) ($row[$colMap['phone']] ?? ''));
            if ($phoneRaw === '-') {
                $phoneRaw = '';
            }

            $results[] = [
                'source_no' => $sourceNo,
                'name' => mb_substr($name, 0, 160, 'UTF-8'),
                'phone_raw' => mb_substr($phoneRaw, 0, 64, 'UTF-8'),
                'gender' => $colMap['gender'] !== null ? trim((string) ($row[$colMap['gender']] ?? '')) : null,
                'salutation' => $colMap['salutation'] !== null ? trim((string) ($row[$colMap['salutation']] ?? '')) : null,
                'name_suffix' => $colMap['name_suffix'] !== null ? trim((string) ($row[$colMap['name_suffix']] ?? '')) : null,
                'category' => $colMap['category'] !== null ? trim((string) ($row[$colMap['category']] ?? '')) : null,
            ];
        }

        return $results;
    }
}
