<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

final class BusinessTime
{
    public const TZ = 'Asia/Hebron';

    public static function parseLocalToUtc(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, self::TZ)->utc();
    }

    public static function toLocal(?CarbonInterface $dt): ?CarbonInterface
    {
        return $dt?->copy()->setTimezone(self::TZ);
    }

    public static function formatLocal(?CarbonInterface $dt, string $format = 'Y-m-d H:i'): string
    {
        return $dt ? $dt->copy()->setTimezone(self::TZ)->format($format) : '—';
    }

    public static function toDateTimeLocalInput(?CarbonInterface $dt): string
    {
        return $dt ? $dt->copy()->setTimezone(self::TZ)->format('Y-m-d\TH:i') : '';
    }
}
