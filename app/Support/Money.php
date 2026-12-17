<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    /**
     * Parse an ILS decimal amount into integer agorot using half-up rounding.
     */
    public static function toAgorot(string|int $amount): int
    {
        $normalized = trim((string) $amount);

        if (! preg_match('/^\d+(?:\.(\d+))?$/', $normalized, $matches)) {
            throw new InvalidArgumentException('Invalid non-negative ILS amount.');
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
        $padded = str_pad($fraction, 3, '0');
        $cents = (int) substr($padded, 0, 2);
        $thirdDigit = (int) substr($padded, 2, 1);

        $agorot = ((int) $whole * 100) + $cents;

        if ($thirdDigit >= 5) {
            $agorot++;
        }

        return $agorot;
    }

    public static function fromAgorot(int $agorot): string
    {
        $sign = $agorot < 0 ? '-' : '';
        $abs = abs($agorot);
        $whole = intdiv($abs, 100);
        $cents = $abs % 100;

        return sprintf('%s%d.%02d', $sign, $whole, $cents);
    }

    /**
     * Parse a percentage string (e.g. "20" or "12.5") into basis points (2000 or 1250).
     */
    public static function toBasisPoints(string|int $percent): int
    {
        $bps = self::toAgorot($percent);
        if ($bps < 0 || $bps > 10000) {
            throw new InvalidArgumentException('Percentage must be between 0 and 100.');
        }

        return $bps;
    }

    /**
     * Apply a percentage discount (in basis points, 10000 = 100%) using exact integer half-up rounding.
     */
    public static function applyPercentageDiscount(int $baseAgorot, int $basisPoints): int
    {
        if ($baseAgorot < 0 || $basisPoints < 0 || $basisPoints > 10000) {
            throw new InvalidArgumentException('Invalid base amount or discount percentage.');
        }

        // discount = round_half_up(baseAgorot * basisPoints / 10000)
        $numerator = $baseAgorot * $basisPoints;
        $discount = intdiv($numerator + 5000, 10000);

        return max(0, $baseAgorot - $discount);
    }

    public static function multiply(int $unitAgorot, int $quantity): int
    {
        if ($quantity < 0) {
            throw new InvalidArgumentException('Quantity cannot be negative.');
        }

        return $unitAgorot * $quantity;
    }
}
