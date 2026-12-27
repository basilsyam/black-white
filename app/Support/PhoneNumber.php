<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final class PhoneNumber
{
    public static function normalizeWithCallingCode(?string $callingCode, ?string $phone, ?string $region = null): ?string
    {
        if (! is_string($callingCode) || ! preg_match('/^\+[1-9]\d{0,3}$/D', $callingCode) || ! is_string($phone)) {
            return null;
        }
        $util = PhoneNumberUtil::getInstance();
        $code = (int) substr($callingCode, 1);
        $region = strtoupper((string) $region);
        if ($region !== '' && $util->getCountryCodeForRegion($region) !== $code) {
            return null;
        }
        if ($region === '') {
            $region = $util->getRegionCodeForCountryCode($code);
        }
        if ($region === 'ZZ' || $region === '001') {
            return null;
        }
        $raw = trim($phone);
        if ($raw === '' || ! preg_match('/^\+?[\d\s().-]+$/D', $raw)) {
            return null;
        }
        // A pasted international number is authoritative; never prepend the selected code twice.
        if (str_starts_with($raw, '+') || str_starts_with($raw, '00')) {
            $international = str_starts_with($raw, '00') ? '+'.substr($raw, 2) : $raw;
            $parsed = self::parse($international, null);
            if ($parsed !== null) {
                return $parsed;
            }
            $digits = preg_replace('/\D+/', '', $international);
            if (str_starts_with($digits, (string) $code.(string) $code)) {
                return self::parse('+'.substr($digits, strlen((string) $code)), null);
            }

            return null;
        }
        $national = self::parse($raw, $region);
        if ($national !== null) {
            return $national;
        }
        $digits = preg_replace('/\D+/', '', $raw);
        // Accept an international number pasted without '+', while preserving normal local numbers.
        if (str_starts_with($digits, (string) $code)) {
            return self::parse('+'.$digits, null);
        }

        return null;
    }

    public static function normalizeE164(?string $phone): ?string
    {
        return is_string($phone) ? self::parse(trim($phone), null) : null;
    }

    // Coupon reservation keys historically use digits without '+'. Preserve stored keys.
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $international = self::normalizeE164($phone);
        if ($international !== null) {
            return substr($international, 1);
        }
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0') && strlen($digits) >= 10) {
            $digits = '970'.substr($digits, 1);
        } elseif (strlen($digits) === 9 && str_starts_with($digits, '5')) {
            $digits = '970'.$digits;
        }

        return $digits !== '' ? $digits : null;
    }

    public static function regions(): array
    {
        $util = PhoneNumberUtil::getInstance();
        $regions = [];
        foreach ($util->getSupportedRegions() as $region) {
            $regions[$region] = '+'.$util->getCountryCodeForRegion($region);
        }
        uksort($regions, static function (string $a, string $b): int {
            $priority = ['PS' => 0, 'IL' => 1];

            return ($priority[$a] ?? 2) <=> ($priority[$b] ?? 2) ?: strcmp($a, $b);
        });

        return $regions;
    }

    public static function regionFor(?string $phone): string
    {
        if (is_string($phone) && str_starts_with($phone, '+')) {
            try {
                $util = PhoneNumberUtil::getInstance();
                $region = $util->getRegionCodeForNumber($util->parse($phone));
                if ($region !== null && isset(self::regions()[$region])) {
                    return $region;
                }
            } catch (NumberParseException) {
                // Keep the default selector without altering a historic number.
            }
        }

        return 'PS';
    }

    public static function nationalInput(?string $phone): string
    {
        if (! is_string($phone) || trim($phone) === '') {
            return '';
        }

        $trimmed = trim($phone);
        if (preg_match('/^\+972(5[69]\d{7})$/', $trimmed, $m)) {
            return $m[1];
        }
        if (str_starts_with($trimmed, '+')) {
            try {
                $util = PhoneNumberUtil::getInstance();
                $parsed = $util->parse($trimmed);
                if ($util->isValidNumber($parsed)) {
                    return (string) $parsed->getNationalNumber();
                }
            } catch (NumberParseException) {
                // Fall back to the stored string so legacy numbers remain visible.
            }
        }

        return $trimmed;
    }

    public static function hasDuplicateCallingCode(?string $callingCode, ?string $phone): bool
    {
        if (! is_string($callingCode) || ! preg_match('/^\+[1-9]\d{0,3}$/', $callingCode) || ! is_string($phone)) {
            return false;
        }

        $raw = trim($phone);
        if ($raw === '') {
            return false;
        }

        $codeDigits = substr($callingCode, 1);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (str_starts_with($raw, '+') || str_starts_with($raw, '00')) {
            return true;
        }

        // e.g. user picked +972 and typed 972599982722 (with 972 prefix and total length > national)
        if (str_starts_with($digits, $codeDigits) && strlen($digits) > strlen($codeDigits) + 6) {
            return true;
        }

        return false;
    }

    public static function whatsappDigits(?string $phone): ?string
    {
        if (! is_string($phone) || trim($phone) === '') {
            return null;
        }

        $trimmed = trim($phone);
        $candidate = preg_match('/^[1-9]\d{6,14}$/', $trimmed) ? '+'.$trimmed : $trimmed;
        $e164 = self::normalizeE164($candidate);
        if ($e164 === null) {
            return null;
        }

        $digits = substr($e164, 1);

        return preg_match('/^[1-9]\d{6,14}$/', $digits) ? $digits : null;
    }

    private static function parse(string $input, ?string $region): ?string
    {
        $trimmed = trim($input);
        if (preg_match('/^\+972(5[69]\d{7})$/', $trimmed, $m)) {
            return '+972'.$m[1];
        }
        if ($region === 'IL' && preg_match('/^0?(5[69]\d{7})$/', preg_replace('/[\s().-]+/', '', $trimmed) ?? '', $m)) {
            return '+972'.$m[1];
        }

        try {
            $util = PhoneNumberUtil::getInstance();
            $parsed = $util->parse($trimmed, $region);

            return $util->isValidNumber($parsed) ? $util->format($parsed, PhoneNumberFormat::E164) : null;
        } catch (NumberParseException) {
            return null;
        }
    }
}
