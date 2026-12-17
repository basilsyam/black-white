<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TransferAccount extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'internal_name',
        'bank_name',
        'account_holder',
        'account_number',
        'iban',
        'notes',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->latest('paid_at');
    }

    public function scopeEligible(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNull('deleted_at');
    }

    public function toSnapshot(): array
    {
        return [
            'id' => $this->id,
            'internal_name' => $this->internal_name,
            'bank_name' => $this->bank_name,
            'account_holder' => $this->account_holder,
            'account_number' => $this->account_number,
            'iban' => $this->iban,
        ];
    }
}
