<?php

namespace App\Services;

class PhoneNormalizer
{
    /**
     * Normalize Bangladeshi mobile numbers into canonical 11-digit format (01XXXXXXXXX).
     *
     * Examples:
     *   +8801712345678 -> 01712345678
     *   8801712345678  -> 01712345678
     *   01712-345678   -> 01712345678
     *   1712345678     -> 01712345678 (when Excel strips leading zero)
     */
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        // Convert Bangla digits (০-৯) to ASCII digits if present in spreadsheets
        $bangla = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $ascii = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $cleaned = str_replace($bangla, $ascii, trim($raw));

        // Remove spaces, dashes, parentheses, dots, plus signs
        $digits = preg_replace('/[^\d]/', '', $cleaned) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
            $digits = '0'.substr($digits, 3);
        } elseif (str_starts_with($digits, '008801') && strlen($digits) === 15) {
            $digits = '0'.substr($digits, 5);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    public static function isValidBangladeshMobile(?string $normalized): bool
    {
        if ($normalized === null) {
            return false;
        }

        return (bool) preg_match('/^01[3-9]\d{8}$/', $normalized);
    }

    public static function normalizeAndValidate(?string $raw): ?string
    {
        $normalized = self::normalize($raw);

        return self::isValidBangladeshMobile($normalized) ? $normalized : null;
    }

    public static function mask(?string $phone): ?string
    {
        if ($phone === null || strlen($phone) < 7) {
            return $phone;
        }

        return substr($phone, 0, 3).'****'.substr($phone, -4);
    }

    /**
     * Protect CSV/XLSX cells from spreadsheet formula injection (=, +, -, @, tab, CR).
     */
    public static function sanitizeSpreadsheetCell(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
