<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class MediaAsset extends Model
{
    protected $fillable = [
        'disk',
        'original_filename',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'variants',
        'checksum',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'variants' => 'array',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(string $size = 'detail'): ?string
    {
        $variants = is_array($this->variants) ? $this->variants : [];
        $variant = $variants[$size] ?? (reset($variants) ?: null);
        if (! is_array($variant) || empty($variant['path'])) {
            return null;
        }

        $cdn = config('media.cdn_url');
        if (is_string($cdn) && $cdn !== '') {
            return rtrim($cdn, '/').'/'.ltrim($variant['path'], '/');
        }

        // Public local media should follow the current request host. APP_URL may
        // differ from the host/port used by the local preview or a reverse proxy.
        if ($this->disk === 'public') {
            return '/storage/'.ltrim($variant['path'], '/');
        }

        return Storage::disk($this->disk)->url($variant['path']);
    }

    public function srcset(array $sizes = ['card', 'detail', 'gallery']): string
    {
        $parts = [];
        foreach ($sizes as $size) {
            $variant = $this->variants[$size] ?? null;
            if (is_array($variant) && ! empty($variant['path']) && ! empty($variant['width'])) {
                $url = $this->url($size);
                if ($url !== null) {
                    $parts[] = "{$url} {$variant['width']}w";
                }
            }
        }

        return implode(', ', $parts);
    }
}
