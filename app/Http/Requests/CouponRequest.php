<?php

namespace App\Http\Requests;

use App\Models\Coupon;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class CouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        $types = array_filter([
            $this->route('coupon')?->type,
            $this->input('type'),
        ]);
        $permissions = collect($types)->map(fn (string $type) => $type === 'delivery'
            ? 'promotions.manage_delivery_coupons'
            : 'promotions.manage_merchandise_coupons')->unique()->all();

        return $permissions !== [] && Gate::any($permissions);
    }

    public function rules(): array
    {
        $type = $this->input('type', $this->route('coupon')?->type);
        $methods = $type === 'delivery' ? Coupon::DELIVERY_METHODS : Coupon::MERCHANDISE_METHODS;
        $scopes = $type === 'delivery' ? Coupon::DELIVERY_SCOPES : Coupon::MERCHANDISE_SCOPES;
        $coupon = $this->route('coupon');

        $rules = [
            'code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('coupons', 'code')->ignore($coupon?->id),
            ],
            'name' => ['required', 'string', 'max:160'],
            'description_ar' => ['nullable', 'string', 'max:1000'],
            'description_en' => ['nullable', 'string', 'max:1000'],
            'description_he' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', Rule::in(Coupon::TYPES)],
            'audience' => ['required', Rule::in(Coupon::AUDIENCES)],
            'scope_type' => ['required', Rule::in($scopes)],
            'scope_product_types' => ['nullable', 'array', 'required_if:scope_type,product_types'],
            'scope_product_types.*' => [Rule::in(Product::TYPES)],
            'region_ids' => ['nullable', 'array', 'required_if:scope_type,regions'],
            'region_ids.*' => ['string', 'max:32'],
            'product_ids' => ['nullable', 'array', 'required_if:scope_type,products'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'category_ids' => ['nullable', 'array', 'required_if:scope_type,categories'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'per_phone_limit' => ['nullable', 'integer', 'min:1'],
            'minimum_merchandise_amount' => ['nullable', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];

        foreach (['retail', 'wholesale'] as $audience) {
            $rules["{$audience}_method"] = [
                'nullable',
                Rule::requiredIf(fn () => $this->input('audience') === $audience),
                Rule::in($methods),
            ];
            $rules["{$audience}_value"] = [
                'nullable',
                'regex:/^\d+(?:\.\d{1,2})?$/',
                function (string $attribute, mixed $value, \Closure $fail) use ($audience, $methods) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $method = $this->input("{$audience}_method");
                    if (! in_array($method, $methods, true)) {
                        return;
                    }
                    if ($method === 'percentage') {
                        try {
                            $bps = Money::toBasisPoints((string) $value);
                            if ($bps <= 0 || $bps > 10000) {
                                $fail(__('coupon.invalid_percentage'));
                            }
                        } catch (InvalidArgumentException) {
                            $fail(__('coupon.invalid_percentage'));
                        }
                    } elseif ($method !== 'free' && Money::toAgorot((string) $value) <= 0) {
                        $fail(__('coupon.invalid_discount'));
                    }
                },
            ];
        }

        if ($coupon !== null) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $selectedAudience = $this->input('audience');
            $retailFilled = $this->filled('retail_method');
            $wholesaleFilled = $this->filled('wholesale_method');

            if ($selectedAudience === 'both' && ! $retailFilled && ! $wholesaleFilled) {
                $validator->errors()->add('retail_method', __('coupon.value_required'));
            }

            foreach (['retail', 'wholesale'] as $audience) {
                $method = $this->input("{$audience}_method");
                $active = $selectedAudience === $audience || ($selectedAudience === 'both' && $this->filled("{$audience}_method"));
                if ($active
                    && $method !== 'free'
                    && in_array($this->input("{$audience}_value"), [null, ''], true)) {
                    $validator->errors()->add("{$audience}_value", __('coupon.value_required'));
                }
            }
            $start = $this->filled('starts_at') ? strtotime((string) $this->input('starts_at')) : false;
            $end = $this->filled('ends_at') ? strtotime((string) $this->input('ends_at')) : false;
            if ($start !== false && $end !== false && $end <= $start) {
                $validator->errors()->add('ends_at', __('coupon.invalid_period'));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function couponPayload(): array
    {
        $data = $this->validated();
        $data['code'] = Coupon::normalizeCode($data['code']);

        if ($data['audience'] === 'both') {
            $hasRetail = ! empty($data['retail_method']);
            $hasWholesale = ! empty($data['wholesale_method']);
            if ($hasRetail && ! $hasWholesale) {
                $data['audience'] = 'retail';
            } elseif ($hasWholesale && ! $hasRetail) {
                $data['audience'] = 'wholesale';
            }
        }

        foreach (['retail', 'wholesale'] as $audience) {
            $method = $data["{$audience}_method"] ?? null;
            $raw = $data["{$audience}_value"] ?? null;
            if ($method === null || ($data['audience'] !== 'both' && $data['audience'] !== $audience)) {
                $data["{$audience}_method"] = null;
                $data["{$audience}_value"] = null;

                continue;
            }
            $data["{$audience}_value"] = match ($method) {
                'percentage' => Money::toBasisPoints((string) $raw),
                'free' => 0,
                default => $raw === null ? null : Money::toAgorot((string) $raw),
            };
        }

        $data['minimum_merchandise_agorot'] = isset($data['minimum_merchandise_amount'])
            ? Money::toAgorot((string) $data['minimum_merchandise_amount'])
            : null;
        unset($data['minimum_merchandise_amount']);

        $data['scope_product_types'] = $data['scope_type'] === 'product_types'
            ? ($data['scope_product_types'] ?? [])
            : null;
        $data['scope_regions'] = $data['scope_type'] === 'regions'
            ? ($data['region_ids'] ?? [])
            : null;
        unset($data['region_ids']);

        return $data;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Coupon::normalizeCode((string) $this->input('code', '')),
            'starts_at' => $this->filled('starts_at')
                ? \Carbon\CarbonImmutable::parse((string) $this->input('starts_at'), config('app.business_timezone', 'Asia/Hebron'))->utc()->toDateTimeString()
                : null,
            'ends_at' => $this->filled('ends_at')
                ? \Carbon\CarbonImmutable::parse((string) $this->input('ends_at'), config('app.business_timezone', 'Asia/Hebron'))->utc()->toDateTimeString()
                : null,
            'minimum_merchandise_amount' => $this->input('minimum_merchandise_amount') ?: null,
        ]);
    }
}
