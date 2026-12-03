<?php

declare(strict_types=1);

namespace App\Support;

class PublicFormInputGuard
{
    /**
     * Multi-token SQL injection exploit signatures designed to avoid false positives on normal medical prose.
     *
     * @var list<string>
     */
    private const SQLI_PATTERNS = [
        '/(?:\'|%27|")\s*(?:or|and)\s*(?:(?:\'|")[^\'"]*(?:\'|")\s*=\s*(?:\'|")[^\'"]*(?:\'|")?|\d+\s*=\s*\d+|true\b)/i',
        '/;\s*(?:drop|alter|truncate|delete\s+from|insert\s+into|update\s+\w+\s+set|exec(?:ute)?|select\b)/i',
        '/\bunion\s+(?:all\s+)?select\b/i',
        '/\b(?:pg_sleep\s*\(|sleep\s*\(\s*\d+|waitfor\s+delay\b|benchmark\s*\(|extractvalue\s*\(|updatexml\s*\(|information_schema\b|xp_cmdshell\b|load_file\s*\(|into\s+outfile\b)/i',
        '/(?:\'|")\s*(?:--|#|\/\*)/',
    ];

    /**
     * Strip invisible ASCII control characters and null bytes.
     */
    public static function stripControlChars(string $value, bool $preserveNewlines = false): string
    {
        if ($preserveNewlines) {
            $normalized = str_replace(["\r\n", "\r"], "\n", $value);
            $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $normalized);

            return is_string($cleaned) ? $cleaned : $normalized;
        }

        $cleaned = preg_replace('/[\x00-\x1F\x7F]/', '', $value);

        return is_string($cleaned) ? $cleaned : $value;
    }

    /**
     * Normalize Indonesian cellular/WhatsApp numbers to canonical 08xxxxxxxxxx format.
     * Inputs containing letters, quotes, or foreign symbols are returned unstripped so validation rejects them.
     */
    public static function normalizeIndonesianPhone(string $raw): string
    {
        $cleaned = trim(self::stripControlChars($raw));
        if ($cleaned === '' || str_contains($cleaned, '--') || preg_match('/^\+?[0-9\s\-.]+$/', $cleaned) !== 1) {
            return $cleaned;
        }

        $compact = preg_replace('/[\s\-.]/', '', $cleaned);
        if (! is_string($compact)) {
            return $cleaned;
        }

        if (str_starts_with($compact, '+628')) {
            return '0'.substr($compact, 3);
        }

        if (str_starts_with($compact, '628')) {
            return '0'.substr($compact, 2);
        }

        return $compact;
    }

    public static function isValidIndonesianPhone(string $normalized): bool
    {
        return preg_match('/^08[1-9][0-9]{7,10}$/', $normalized) === 1;
    }

    /**
     * Trim, strip control characters, and lowercase email addresses without stripping malformed interior chars.
     */
    public static function normalizeEmail(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $cleaned = trim(self::stripControlChars($raw));
        if ($cleaned === '') {
            return null;
        }

        return mb_strtolower($cleaned, 'UTF-8');
    }

    public static function isValidEmail(string $email): bool
    {
        if ($email === '' || strlen($email) > 150 || str_contains($email, '..')) {
            return false;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        if (preg_match('/^[^\s@\'\"<>()\\\\,;:`]+@[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/i', $email) !== 1) {
            return false;
        }

        $atPos = strrpos($email, '@');
        if ($atPos === false) {
            return false;
        }

        $domain = substr($email, $atPos + 1);

        return preg_match('/\.[a-z]{2,}$/i', $domain) === 1;
    }

    public static function normalizePersonName(string $raw): string
    {
        $cleaned = self::stripControlChars($raw);
        $collapsed = preg_replace('/\s+/u', ' ', $cleaned);

        return trim(is_string($collapsed) ? $collapsed : $cleaned);
    }

    /**
     * Allow Unicode letters, spaces, and common name/medical-title punctuation while blocking digits, formulas, and SQL comments.
     */
    public static function isValidPersonName(string $name): bool
    {
        $trimmed = trim($name);
        if ($trimmed === '' || str_contains($trimmed, '--')) {
            return false;
        }

        return preg_match('/^\p{L}[\p{L}\p{M}\s.,\'\x{2019}\-]*$/u', $trimmed) === 1;
    }

    /**
     * Allow short free-form labels (such as "Lainnya" details) while blocking formula prefixes and SQL/HTML injection syntax.
     */
    public static function isValidShortLabel(string $value): bool
    {
        $trimmed = trim($value);
        if ($trimmed === '' || str_contains($trimmed, '--') || preg_match('/^[=+\-@]/', $trimmed) === 1) {
            return false;
        }

        if (self::containsSqlInjectionSignature($trimmed)) {
            return false;
        }

        return preg_match('/^[\p{L}\p{M}0-9\s.,\'\x{2019}\-\/()&]+$/u', $trimmed) === 1;
    }

    public static function normalizeUtm(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $cleaned = trim(self::stripControlChars($raw));

        return $cleaned !== '' ? $cleaned : null;
    }

    public static function isValidUtm(string $value): bool
    {
        if ($value === '' || str_contains($value, '--')) {
            return false;
        }

        return preg_match('/^[A-Za-z0-9_.\-\s]+$/', $value) === 1;
    }

    public static function normalizeMessage(string $raw): string
    {
        return trim(self::stripControlChars($raw, preserveNewlines: true));
    }

    public static function containsSqlInjectionSignature(string $value): bool
    {
        if (trim($value) === '') {
            return false;
        }

        foreach (self::SQLI_PATTERNS as $pattern) {
            if (preg_match($pattern, $value) === 1) {
                return true;
            }
        }

        return false;
    }
}
