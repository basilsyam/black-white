<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupRecord extends Model
{
    protected $fillable = [
        'backup_uuid',
        'backup_type',
        'status',
        'filename',
        'disk_path',
        'size_bytes',
        'db_driver',
        'db_version',
        'archive_checksum',
        'manifest',
        'verification_status',
        'verified_at',
        'error_message',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'manifest' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
