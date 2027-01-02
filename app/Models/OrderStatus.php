<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Lang;

class OrderStatus extends Model
{
    use HasLocalizedAttributes;
    use SoftDeletes;

    public const SEMANTICS = ['pending', 'follow_up', 'no_agreement', 'confirmed', 'delivered', 'canceled'];

    protected $fillable = [
        'code',
        'is_core',
        'fulfillment_semantics',
        'name_ar',
        'name_en',
        'name_he',
        'sort_order',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'is_core' => 'boolean',
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }

    public static function labelFor(string $code, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $key = "order.statuses.{$code}";
        if (Lang::has($key, $locale)) {
            return __($key, [], $locale);
        }

        $record = static::withTrashed()->where('code', $code)->first();
        if ($record !== null) {
            return (string) ($record->{"name_{$locale}"} ?: ($record->name_en ?: $record->name_ar ?: $code));
        }

        return $code;
    }
}
