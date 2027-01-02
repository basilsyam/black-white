<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImportRow extends Model
{
    protected $fillable = [
        'operation_id',
        'row_number',
        'group_code',
        'sku',
        'barcode',
        'action',
        'status',
        'original_values',
        'database_values',
        'proposed_values',
        'corrected_values',
        'errors',
        'warnings',
        'is_corrected',
        'approved_product_id',
        'approved_variant_id',
        'approved_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'original_values' => 'array',
            'database_values' => 'array',
            'proposed_values' => 'array',
            'corrected_values' => 'array',
            'errors' => 'array',
            'warnings' => 'array',
            'is_corrected' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(ProductImportOperation::class, 'operation_id');
    }

    public function effectiveValues(): array
    {
        $base = is_array($this->original_values) ? $this->original_values : [];
        $corrected = is_array($this->corrected_values) ? $this->corrected_values : [];

        return array_replace($base, $corrected);
    }
}
