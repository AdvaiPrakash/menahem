<?php

namespace App\Support;

class PhoneNumberNormalizer
{
    /**
     * Determine whether the given country string represents India.
     */
    public static function isIndia(?string $country): bool
    {
        $normalized = strtolower(trim((string) $country));

        return $normalized === '' || $normalized === 'india' || $normalized === 'in' || $normalized === '+91';
    }

    /**
     * Normalize a phone number consistently without duplicating country codes.
     * Returns null if the input cannot be parsed as a valid phone number.
     */
    public static function normalize(?string $value, ?string $country = 'India'): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        // Reject any alphabetic characters immediately
        if (preg_match('/[a-zA-Z]/', $raw)) {
            return null;
        }

        // Allow only digits, +, spaces, hyphens, parentheses, and dots
        if (! preg_match('/^[\d\s\-\+\(\)\.]+$/', $raw)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }

        if (self::isIndia($country)) {
            // Strip leading +91 / 91 (12 digits) or leading 0 (11 digits)
            if (str_starts_with($raw, '+91')) {
                $national = substr($digits, 2);
            } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                $national = substr($digits, 2);
            } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
                $national = substr($digits, 1);
            } else {
                $national = $digits;
            }

            if (! preg_match('/^[6-9]\d{9}$/', $national)) {
                return null;
            }

            return '+91'.$national;
        }

        // International E.164-compatible check: 7 to 15 digits
        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }

        return str_starts_with($raw, '+') ? '+'.$digits : $digits;
    }
}
