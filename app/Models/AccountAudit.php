<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'target_id', 'action', 'changes'];

    protected $casts = ['changes' => 'array'];
}
