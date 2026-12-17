<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'actor_id',
        'status',
        'status_label',
        'action',
        'changes',
        'reason',
        'order_revision',
        'operation_reference',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'order_revision' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
