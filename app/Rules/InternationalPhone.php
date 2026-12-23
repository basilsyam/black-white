<?php

namespace App\Rules;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class InternationalPhone implements ValidationRule
{
    public function __construct(private ?string $callingCode, private ?string $region = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || PhoneNumber::normalizeWithCallingCode($this->callingCode, $value, $this->region) === null) {
            $fail(__('order.invalid_phone'));
        }
    }
}
