<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'target_id', 'action', 'changes'];

    protected $casts = ['changes' => 'array'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }

    /**
     * Return a localized human-readable label for the audit action.
     */
    public function actionLabel(): string
    {
        $actions = __('accounts.actions');

        return is_array($actions) && isset($actions[$this->action])
            ? $actions[$this->action]
            : $this->action;
    }
}
