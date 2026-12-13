<?php
declare(strict_types=1);

/**
 * Domain helpers for guest names, Indonesian gender/salutation detection,
 * WhatsApp number normalization, invitation URL building, and CSV formula protection.
 */
final class GuestHelper
{
    public const VALID_GENDERS = ['male', 'female', 'couple', 'neutral'];
    public const VALID_DISPLAY_MODES = ['default', 'stacked', 'inline'];
    public const VALID_WA_STATUS = ['pending', 'sent', 'failed'];

    private const MALE_TOKENS = [
        'pak', 'bapak', 'mas', 'bang', 'abang', 'om', 'ustadz', 'haji',
        'rio', 'bayu', 'dimas', 'rijal', 'bintang', 'arman', 'fawaz', 'ilham',
        'alex', 'felix', 'gilbert', 'rifki', 'rifky', 'azriel', 'bisma', 'eri',
        'sugik', 'brian', 'rizky', 'rizki', 'balya', 'ferdy', 'adam', 'putra',
        'dedi', 'faris', 'dicky', 'andre', 'rama', 'alif', 'arif', 'zaki', 'edo',
        'akmal', 'hanif', 'ibrahim', 'faisal', 'qushay', 'adnan', 'didin',
        'chandra', 'daffa', 'alman', 'bima', 'vanza', 'archi', 'niko', 'daniel',
        'vishal', 'alam', 'fadhil', 'suud', 'riyo', 'habib', 'genta', 'robet',
        'andy', 'benefito', 'sulton', 'yudin', 'aji', 'aldy', 'haviz', 'andro',
        'verdika', 'pram', 'darren', 'faizur', 'juned', 'latif', 'yosapat',
        'yudhadwi', 'nopal', 'fajar', 'topiq', 'tony', 'reyznando', 'hakim',
        'rafif', 'raka', 'fiqhi', 'andhika', 'alwan', 'damar', 'yahya',
        'rangga', 'romi', 'andi', 'agam',
    ];

    private const FEMALE_TOKENS = [
        'ibu', 'bu', 'mba', 'mbak', 'teh', 'teteh', 'neng', 'tante', 'ustadzah',
        'dini', 'putri', 'rizka', 'ina', 'tasya', 'selvi', 'aisyah', 'yuyun',
        'bela', 'sabrina', 'nurul', 'amel', 'devina', 'dila', 'icha', 'elsa',
        'winda', 'ummu', 'lidya', 'dinar', 'anisa', 'dinda', 'rita', 'yunika',
        'nadya', 'juang', 'lendah', 'nanda', 'vita', 'alvin', 'ani', 'nazifah',
        'amanda', 'zila', 'syafia', 'selsa', 'syifa', 'salma', 'kumala', 'widya',
        'tesa', 'wida', 'esti', 'hanifa', 'dewi', 'azizah', 'adel', 'ratna',
        'kartika', 'cessa', 'naura', 'diana', 'diyanah', 'lintang', 'sekar',
        'anggraini',
    ];

    public static function getSettingsMap(PDO $pdo): array
    {
        $defaults = [
            'base_invitation_url' => '',
            'wa_mode' => 'web',
            'invitation_display_mode' => 'stacked',
            'default_male_salutation' => 'Bapak',
            'default_female_salutation' => 'Ibu',
            'default_couple_salutation' => 'Bapak/ Ibu',
            'default_neutral_salutation' => 'Bapak/ Ibu/ Saudara/ i',
            'wa_message_template' => "Assalamu'alaikum Wr. Wb.\n\nKepada Yth. {sapaan} {nama_lengkap},\n\nTanpa mengurangi rasa hormat, perkenankan kami mengundang {sapaan} untuk menghadiri acara pernikahan kami:\n\n*Erga & Rifqi*\nMinggu, 24 Januari 2027\n\nBerikut tautan undangan digital kami:\n{link}\n\nMerupakan suatu kehormatan dan kebahagiaan bagi kami apabila {sapaan} berkenan hadir dan memberikan doa restu.\n\nWassalamu'alaikum Wr. Wb.",
        ];

        $rows = $pdo->query('SELECT setting_key, setting_value FROM app_settings')->fetchAll();
        foreach ($rows as $row) {
            $defaults[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
        return $defaults;
    }

    public static function defaultSalutationForGender(string $gender, array $settings): string
    {
        return match ($gender) {
            'male' => $settings['default_male_salutation'] ?? 'Bapak',
            'female' => $settings['default_female_salutation'] ?? 'Ibu',
            'couple' => $settings['default_couple_salutation'] ?? 'Bapak/ Ibu',
            default => $settings['default_neutral_salutation'] ?? 'Bapak/ Ibu/ Saudara/ i',
        };
    }

    public static function normalizePhoneWA(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '-' || $trimmed === '—') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $trimmed);
        if (!is_string($digits) || $digits === '') {
            return '';
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '620')) {
            $digits = '62' . substr($digits, 3);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }

        $len = strlen($digits);
        if ($len < 8 || $len > 15) {
            return '';
        }
        return $digits;
    }

    /**
     * Detects likely gender and suggested salutation from Indonesian guest names.
     * Prefers 'neutral' when ambiguous so users never accidentally misgender guests.
     */
    public static function detectGenderAndSalutation(string $name, array $settings): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        $lower = mb_strtolower($clean, 'UTF-8');

        if (
            str_contains($lower, '&') ||
            str_contains($lower, '/') ||
            preg_match('/\b(dan|keluarga|sekeluarga|pasangan)\b/u', $lower)
        ) {
            return [
                'gender' => 'couple',
                'salutation' => self::defaultSalutationForGender('couple', $settings),
            ];
        }

        if (preg_match('/^(pak|bapak|mas|bang|abang|om|ustadz|h\.|haji)\b/u', $lower)) {
            return [
                'gender' => 'male',
                'salutation' => self::defaultSalutationForGender('male', $settings),
            ];
        }

        if (preg_match('/^(ibu|bu|mba|mbak|teh|teteh|neng|tante|ustadzah|hj\.|hajjah)\b/u', $lower)) {
            return [
                'gender' => 'female',
                'salutation' => self::defaultSalutationForGender('female', $settings),
            ];
        }

        $tokens = preg_split('/[\s,.-]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($tokens) && count($tokens) > 0) {
            $first = $tokens[0];
            // Exception: 'Mba Alvin' already caught by prefix above; single token 'alvin' or 'nanda'
            if ($first === 'nanda') {
                return [
                    'gender' => 'neutral',
                    'salutation' => self::defaultSalutationForGender('neutral', $settings),
                ];
            }
            if (in_array($first, self::FEMALE_TOKENS, true)) {
                return [
                    'gender' => 'female',
                    'salutation' => self::defaultSalutationForGender('female', $settings),
                ];
            }
            if (in_array($first, self::MALE_TOKENS, true)) {
                return [
                    'gender' => 'male',
                    'salutation' => self::defaultSalutationForGender('male', $settings),
                ];
            }
        }

        return [
            'gender' => 'neutral',
            'salutation' => self::defaultSalutationForGender('neutral', $settings),
        ];
    }

    public static function formatFullDisplayName(string $name, string $suffix): string
    {
        $n = trim($name);
        $s = trim($suffix);
        return $s !== '' ? ($n . ' ' . $s) : $n;
    }

    public static function resolveBaseInvitationUrl(array $settings): string
    {
        $configured = trim((string) ($settings['base_invitation_url'] ?? ''));
        if ($configured !== '') {
            return rtrim($configured, '/') . '/';
        }
        $scheme = Security::isHttpsRequest() ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080');
        // Strip unexpected characters from HTTP_HOST
        $host = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $host) ?: '127.0.0.1:8080';
        return $scheme . '://' . $host . '/java-13/';
    }

    public static function buildInvitationUrl(string $baseUrl, array $guest, string $globalDisplayMode): string
    {
        $fullName = self::formatFullDisplayName((string) $guest['name'], (string) ($guest['name_suffix'] ?? ''));
        $salutation = trim((string) ($guest['salutation'] ?? ''));
        $guestMode = (string) ($guest['display_mode'] ?? 'default');
        $effectiveMode = $guestMode === 'default' ? $globalDisplayMode : $guestMode;

        $query = [];
        if ($salutation !== '') {
            $query['sapaan'] = $salutation;
        }
        $query['to'] = $fullName;
        if ($effectiveMode === 'inline') {
            $query['mode'] = 'inline';
        }

        $sep = str_contains($baseUrl, '?') ? '&' : '?';
        return $baseUrl . $sep . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public static function renderWhatsAppMessage(array $guest, array $settings, string $invitationUrl): string
    {
        $salutation = trim((string) ($guest['salutation'] ?? ''));
        if ($salutation === '') {
            $salutation = $settings['default_neutral_salutation'] ?? 'Bapak/ Ibu/ Saudara/ i';
        }
        $name = trim((string) ($guest['name'] ?? ''));
        $suffix = trim((string) ($guest['name_suffix'] ?? ''));
        $fullName = self::formatFullDisplayName($name, $suffix);

        $template = (string) ($settings['wa_message_template'] ?? '');
        $replacements = [
            '{sapaan}' => $salutation,
            '{nama}' => $name,
            '{nama_tambahan}' => $suffix,
            '{nama_lengkap}' => $fullName,
            '{link}' => $invitationUrl,
        ];

        $rendered = strtr($template, $replacements);
        // Clean double spaces caused by empty {nama_tambahan}
        return preg_replace('/[ \t]{2,}/', ' ', $rendered) ?? $rendered;
    }

    public static function buildWhatsAppUrl(string $phoneWa, string $message, string $waMode): string
    {
        $cleanDigits = preg_replace('/\D+/', '', $phoneWa) ?? '';
        if ($cleanDigits === '') {
            return '';
        }
        $encodedText = rawurlencode($message);
        if ($waMode === 'wa_me') {
            return "https://wa.me/{$cleanDigits}?text={$encodedText}";
        }
        return "https://web.whatsapp.com/send?phone={$cleanDigits}&text={$encodedText}";
    }

    public static function enrichGuestRow(array $row, array $settings, string $baseUrl): array
    {
        $globalMode = (string) ($settings['invitation_display_mode'] ?? 'stacked');
        $waMode = (string) ($settings['wa_mode'] ?? 'web');
        $invUrl = self::buildInvitationUrl($baseUrl, $row, $globalMode);
        $waMsg = self::renderWhatsAppMessage($row, $settings, $invUrl);
        $waUrl = self::buildWhatsAppUrl((string) ($row['phone_wa'] ?? ''), $waMsg, $waMode);

        $row['id'] = (int) $row['id'];
        $row['source_no'] = $row['source_no'] !== null ? (int) $row['source_no'] : null;
        $row['full_display_name'] = self::formatFullDisplayName((string) $row['name'], (string) ($row['name_suffix'] ?? ''));
        $row['invitation_url'] = $invUrl;
        $row['wa_message'] = $waMsg;
        $row['wa_url'] = $waUrl;
        return $row;
    }

    public static function sanitizeCsvCell(string $value): string
    {
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
