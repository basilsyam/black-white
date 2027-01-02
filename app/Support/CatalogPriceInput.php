<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class CatalogPriceInput
{
    public static function amount(string|int|null $value): ?int
    {
        if (is_string($value) && strcasecmp(trim($value), 'N') === 0) {
            return null;
        }

        if ($value === null || trim((string) $value) === '') {
            throw ValidationException::withMessages(['price' => __('validation.required', ['attribute' => 'price'])]);
        }

        $amount = Money::toAgorot($value);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['price' => __('validation.min.numeric', ['attribute' => 'price', 'min' => 0.01])]);
        }

        return $amount;
    }

    public static function discount(string|int|null $value): int
    {
        if ($value === null || trim((string) $value) === '' || (is_string($value) && strcasecmp(trim($value), 'N') === 0)) {
            return 0;
        }

        $bps = Money::toBasisPoints($value);
        if ($bps >= 10000) {
            throw ValidationException::withMessages(['discount' => __('validation.lt.numeric', ['attribute' => 'discount', 'value' => 100])]);
        }

        return $bps;
    }

    public static function audience(?int $retail, ?int $wholesale): string
    {
        if ($retail === null && $wholesale === null) {
            throw ValidationException::withMessages(['retail_price' => __('pricing.audience_required')]);
        }

        return $retail === null ? 'wholesale' : ($wholesale === null ? 'retail' : 'both');
    }
}
