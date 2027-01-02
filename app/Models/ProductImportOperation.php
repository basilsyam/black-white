<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductImportOperation extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_VALIDATED = 'validated';

    public const STATUS_PARTIALLY_APPROVED = 'partially_approved';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'operation_uuid',
        'created_by',
        'original_filename',
        'storage_path',
        'template_version',
        'mode',
        'status',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'approved_rows',
        'summary',
        'reimport_confirmed',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'invalid_rows' => 'integer',
            'approved_rows' => 'integer',
            'summary' => 'array',
            'reimport_confirmed' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ProductImportRow::class, 'operation_id')->orderBy('row_number');
    }
}
