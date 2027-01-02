<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use App\Support\PublicCatalogCache;
use Illuminate\Database\Eloquent\Model;

class HomePriceFilter extends Model
{
    use HasLocalizedAttributes;

    protected static function booted(): void
    {
        static::saved(static fn (self $m) => PublicCatalogCache::forgetHomePriceFilters($m->market ?? 'PS'));
        static::deleted(static fn (self $m) => PublicCatalogCache::forgetHomePriceFilters($m->market ?? 'PS'));
    }

    protected $fillable = [
        'market',
        'threshold_agorot',
        'minimum_agorot',
        'label_ar',
        'label_en',
        'label_he',
        'is_active',
        'sort_order',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'threshold_agorot' => 'integer',
            'minimum_agorot' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function displayLabel(): string
    {
        $custom = $this->localized('label');
        if (is_string($custom) && trim($custom) !== '') {
            return trim($custom);
        }

        $formatAmount = static function (int $agorot): string {
            if ($agorot % 100 === 0) {
                return (string) intdiv($agorot, 100);
            }

            return rtrim(rtrim(number_format($agorot / 100, 2, '.', ''), '0'), '.');
        };

        if ($this->threshold_agorot === PHP_INT_MAX) {
            return __('cu04.from_amount', ['amount' => $formatAmount((int) ($this->minimum_agorot ?? 0))]);
        }
        $amount = $formatAmount((int) $this->threshold_agorot);
        $min = $formatAmount((int) ($this->minimum_agorot ?? 0));

        return $this->minimum_agorot > 0
            ? __('cu04.range_amount', ['min' => $min, 'max' => $amount])
            : __('f08.price.under_amount', ['amount' => $amount]);
    }

    /**
     * @return array{prefix: string, amount: string, currency: string}
     */
    public function displayParts(): array
    {
        $formatAmount = static function (int $agorot): string {
            if ($agorot % 100 === 0) {
                return (string) intdiv($agorot, 100);
            }

            return rtrim(rtrim(number_format($agorot / 100, 2, '.', ''), '0'), '.');
        };

        if ($this->threshold_agorot === PHP_INT_MAX) {
            return [
                'prefix' => __('f08.price.above_label'),
                'amount' => $formatAmount((int) ($this->minimum_agorot ?? 0)),
                'currency' => '₪',
            ];
        }

        $amount = $formatAmount((int) $this->threshold_agorot);
        $min = $formatAmount((int) ($this->minimum_agorot ?? 0));

        return [
            'prefix' => $this->minimum_agorot > 0
                ? __('f08.price.range_prefix', ['min' => $min])
                : __('f08.price.under_prefix'),
            'amount' => $amount,
            'currency' => '₪',
        ];
    }
}
