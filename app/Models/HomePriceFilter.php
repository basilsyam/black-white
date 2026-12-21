<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Model;

class HomePriceFilter extends Model
{
    use HasLocalizedAttributes;

    protected $fillable = [
        'market',
        'threshold_agorot',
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

        $amount = $this->threshold_agorot % 100 === 0
            ? (string) intdiv($this->threshold_agorot, 100)
            : number_format($this->threshold_agorot / 100, 2, '.', '');

        return __('f08.price.under_amount', ['amount' => $amount]);
    }
}
