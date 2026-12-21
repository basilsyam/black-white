<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeSectionConfig extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'is_enabled',
        'version',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'version' => 'integer',
        ];
    }
}
