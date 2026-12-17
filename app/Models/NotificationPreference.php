<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'key',
        'value',
        'updated_by',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'updated_at' => 'datetime',
        ];
    }

    public static function getInt(string $key, int $default): int
    {
        $val = static::where('key', $key)->value('value');

        return is_numeric($val) ? (int) $val : $default;
    }

    public static function getBool(string $key, bool $default): bool
    {
        $val = static::where('key', $key)->value('value');
        if ($val === null) {
            return $default;
        }

        return in_array(strtolower((string) $val), ['1', 'true', 'yes'], true);
    }

    public static function setValue(string $key, string $value, ?int $actorId = null): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'updated_by' => $actorId, 'updated_at' => now()]
        );
    }
}
