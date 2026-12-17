<?php

namespace App\Support;

final class PhoneNumber
{
    public static function normalizeWithCallingCode(?string $callingCode, ?string $phone): ?string
    {
        if ($callingCode === null || $phone === null) {
            return null;
        }

        $country = preg_replace('/\D+/', '', $callingCode) ?? '';
        $local = preg_replace('/\D+/', '', $phone) ?? '';
        if ($country === '' || $local === '') {
            return null;
        }

        if (str_starts_with($local, $country)) {
            $local = substr($local, strlen($country));
        }
        if (str_starts_with($local, '0')) {
            $local = substr($local, 1);
        }

        $combined = $country.$local;

        return self::normalize($combined);
    }

    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '970') || str_starts_with($digits, '972')) {
            return $digits;
        }

        if (str_starts_with($digits, '0') && strlen($digits) >= 10) {
            return '970'.substr($digits, 1);
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '5')) {
            return '970'.$digits;
        }

        return $digits;
    }
}
