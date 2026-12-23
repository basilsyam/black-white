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

    private static function parse(string $input, ?string $region): ?string
    {
        try {
            $util = PhoneNumberUtil::getInstance();
            $parsed = $util->parse($input, $region);

            return $util->isValidNumber($parsed) ? $util->format($parsed, PhoneNumberFormat::E164) : null;
        } catch (NumberParseException) {
            return null;
        }
    }
}
