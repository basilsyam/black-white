<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RestoreAudit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'backup_record_id',
        'pre_restore_backup_id',
        'actor_id',
        'status',
        'verification_report',
        'error_message',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'verification_report' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
