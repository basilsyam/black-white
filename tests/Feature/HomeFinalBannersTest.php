<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class HomeFinalBannersTest extends TestCase
{
    public function test_approved_assets_and_live_translations_render_in_each_locale(): void
    {
        $kinds = ['perfumes' => 'f02.phrase', 'offers' => 'f07.phrase', 'gift_boxes' => 'f03.gift_boxes.phrase', 'bakhoor' => 'f03.bakhoor.phrase', 'picks' => 'f08.picks.phrase'];

        foreach (['ar', 'en', 'he'] as $locale) {
            app()->setLocale($locale);
            foreach ($kinds as $kind => $key) {
                $phrase = __($key);
                $this->assertNotSame($key, $phrase);
                $html = Blade::render('<x-home-section-banner :kind="$kind" :phrase="$phrase" />', compact('kind', 'phrase'));
                $this->assertStringContainsString(e($phrase), $html);
                $this->assertSame(1, substr_count($html, '<img '));
                $this->assertStringContainsString('loading="lazy"', $html);
                $this->assertStringContainsString('width="2172" height="724"', $html);
                $asset = match ($kind) {
                    'gift_boxes' => 'gift-boxes', 'picks' => 'selected-products', default => $kind,
                };
                foreach ([480, 720, 960, 1200, 1440, 1920, 2172] as $width) {
                    $this->assertStringContainsString("{$asset}-{$width}.webp {$width}w", $html);
                    $size = getimagesize(public_path("media/banners/final-v1/{$asset}/{$asset}-{$width}.webp"));
                    $this->assertSame([$width, intdiv($width, 3)], [$size[0], $size[1]]);
                }
            }
        }
    }

    public function test_empty_sections_do_not_render_or_request_a_banner(): void
    {
        foreach (['perfumes', 'offers', 'gift_boxes', 'bakhoor'] as $collection) {
            $html = Blade::render('<x-featured-perfumes :collection="$collection" :items="$items" />', ['collection' => $collection, 'items' => collect()]);
            $this->assertStringNotContainsString('final-v1', $html);
        }
        $html = Blade::render('<x-home-picks :items="$items" />', ['items' => collect()]);
        $this->assertStringNotContainsString('final-v1', $html);
    }
}
