<?php

namespace App\Support;

use App\Models\StorefrontLink;
use Illuminate\Support\Facades\Schema;

class StorefrontLinks
{
    private ?array $values = null;

    public function get(string $key): ?string
    {
        if (! in_array($key, ['whatsapp', 'instagram', 'facebook'], true)) {
            return null;
        }
        $this->values ??= Schema::hasTable('storefront_links')
            ? StorefrontLink::query()->pluck('value', 'key')->all()
            : [];

        return array_key_exists($key, $this->values) ? $this->values[$key] : config('social.'.$key);
    }

    public function whatsappUrl(?string $text = null): string
    {
        $raw = (string) ($this->get('whatsapp') ?? config('social.whatsapp', '+972597850193'));
        $digits = preg_replace('/\D+/', '', $raw) ?: '972597850193';
        $url = 'https://wa.me/'.$digits;

        return $text !== null && trim($text) !== ''
            ? $url.'?text='.rawurlencode($text)
            : $url;
    }
}
