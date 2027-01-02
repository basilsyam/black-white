<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class LocalizationAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_locale_key_sets_match(): void
    {
        $locales = ['ar', 'en', 'he'];
        $files = glob(lang_path('en/*.php')) ?: [];

        foreach ($files as $file) {
            $name = basename($file);
            $sets = [];
            foreach ($locales as $locale) {
                $data = require lang_path("{$locale}/{$name}");
                $sets[$locale] = $this->flatten($data);
            }

            $this->assertEquals(
                $sets['en'],
                $sets['ar'],
                "Arabic keys differ from English in {$name}",
            );
            $this->assertEquals(
                $sets['en'],
                $sets['he'],
                "Hebrew keys differ from English in {$name}",
            );
        }
    }

    public function test_locale_placeholders_match(): void
    {
        $locales = ['ar', 'en', 'he'];
        $files = glob(lang_path('en/*.php')) ?: [];
        $mismatches = [];

        foreach ($files as $file) {
            $name = basename($file);
            $maps = [];
            foreach ($locales as $locale) {
                $maps[$locale] = $this->flattenValues(require lang_path("{$locale}/{$name}"));
            }

            foreach ($maps['en'] as $key => $enVal) {
                if (! is_string($enVal)) {
                    continue;
                }
                $enParams = $this->extractPlaceholders($enVal);
                foreach (['ar', 'he'] as $loc) {
                    $val = $maps[$loc][$key] ?? null;
                    if (! is_string($val)) {
                        continue;
                    }
                    $locParams = $this->extractPlaceholders($val);
                    if ($enParams !== $locParams) {
                        $mismatches[] = "{$name}:{$key} [en=".implode(',', $enParams)." vs {$loc}=".implode(',', $locParams).']';
                    }
                }
            }
        }

        $this->assertSame([], $mismatches, "Translation placeholder mismatches:\n".implode("\n", $mismatches));
    }

    public function test_static_translation_keys_exist_in_all_locales(): void
    {
        $locales = ['ar', 'en', 'he'];
        $dirs = [app_path(), resource_path('views'), base_path('routes')];
        $knownFiles = array_map(fn ($p) => basename($p, '.php'), glob(lang_path('en/*.php')) ?: []);
        $missing = [];

        foreach ($dirs as $dir) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $content = file_get_contents($file->getPathname());
                if (preg_match_all('/(?:__|trans|@lang)\(\s*[\'"]([a-z0-9_]+\.[a-zA-Z0-9_.\-]+)[\'"]\s*[,)]/', $content, $matches)) {
                    foreach ($matches[1] as $key) {
                        $prefix = explode('.', $key)[0];
                        if (! in_array($prefix, $knownFiles, true)) {
                            // Ignore dynamic prefix or non-lang helper strings unless they look like missing namespaces
                            continue;
                        }
                        foreach ($locales as $locale) {
                            if (! Lang::has($key, $locale)) {
                                $missing[] = "{$key} [{$locale}] in ".str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                            }
                        }
                    }
                }
            }
        }

        $missing = array_values(array_unique($missing));
        $this->assertSame([], $missing, "Missing static translation keys:\n".implode("\n", $missing));
    }

    public function test_key_pages_render_without_raw_translation_keys_and_with_correct_direction(): void
    {
        $user = User::factory()->create([
            'account_type' => 'customer',
            'active' => true,
        ]);

        $routes = [
            '/' => false,
            '/catalog/perfumes' => false,
            '/catalog/bakhoor' => false,
            '/catalog/gift-boxes' => false,
            '/catalog/offers' => false,
            '/cart' => false,
            '/wishlist' => false,
            '/login' => false,
            '/account' => true,
            '/account/orders' => true,
        ];

        $knownPrefixes = array_map(fn ($p) => basename($p, '.php'), glob(lang_path('en/*.php')) ?: []);
        $prefixPattern = '/\b('.implode('|', array_map(fn ($p) => preg_quote($p, '/'), $knownPrefixes)).')\.[a-z][a-z0-9_]*(?:\.[a-z0-9_]+)*/';

        foreach (['ar' => 'rtl', 'en' => 'ltr', 'he' => 'rtl'] as $locale => $expectedDir) {
            foreach ($routes as $path => $auth) {
                if ($auth) {
                    $this->actingAs($user);
                } else {
                    auth()->logout();
                }
                $response = $this->get("{$path}?lang={$locale}");
                $response->assertOk();

                $html = $response->getContent();
                $this->assertStringContainsString("dir=\"{$expectedDir}\"", $html, "Wrong text direction on {$path} ({$locale})");

                // Strip script/style/tags to inspect visible text only
                $visible = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html);
                $visible = preg_replace('/<style\b[^>]*>.*?<\/style>/is', ' ', $visible);
                $visible = html_entity_decode(strip_tags($visible), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (preg_match_all($prefixPattern, $visible, $matches)) {
                    $hits = array_values(array_unique(array_filter(
                        $matches[0],
                        fn ($hit) => ! str_starts_with($hit, 'order.bw') && ! preg_match('/\.(?:jpg|jpeg|png|webp|svg|css|js|html|php)$/i', $hit),
                    )));
                    $this->assertSame([], $hits, "Raw translation keys on {$path} ({$locale}): ".implode(', ', $hits));
                }
            }
        }
    }

    public function test_fixed_blade_text_is_localized(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php'
                || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $file = $file->getPathname();
            if (str_ends_with($file, 'welcome.blade.php')) {
                continue;
            }

            $content = file_get_contents($file);
            $content = preg_replace('/@php\b.*?@endphp/s', '', $content);
            // Blade directive expressions are code, not text rendered to a visitor.
            $content = preg_replace('/@[a-zA-Z_][a-zA-Z0-9_]*\s*\([^\r\n]*\)/', '', $content);
            preg_match_all('/(?<!-)>\s*([^<{]+)</', $content, $matches);
            foreach ($matches[1] as $text) {
                $text = trim($text);
                if ($text !== ''
                    && ! str_starts_with($text, '@')
                    && ! str_contains($text, '{{')
                    && ! str_contains($text, '}}')
                    && ! str_contains($text, '=>')
                    && ! str_contains($text, '@')
                    && preg_match('/[A-Za-z]{2}/', $text)) {
                    $this->fail("Hardcoded fixed text in {$file}: {$text}");
                }
            }
        }

        $this->assertTrue(true);
    }

    private function flatten(array $data, string $prefix = ''): array
    {
        $keys = [];
        foreach ($data as $key => $value) {
            $current = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if (is_array($value)) {
                $keys = array_merge($keys, $this->flatten($value, $current));
            } else {
                $keys[] = $current;
            }
        }

        sort($keys);

        return $keys;
    }

    private function flattenValues(array $data, string $prefix = ''): array
    {
        $values = [];
        foreach ($data as $key => $value) {
            $current = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if (is_array($value)) {
                $values = array_merge($values, $this->flattenValues($value, $current));
            } else {
                $values[$current] = $value;
            }
        }

        return $values;
    }

    /**
     * @return array<int, string>
     */
    private function extractPlaceholders(string $text): array
    {
        preg_match_all('/(?<![:\w]):([a-zA-Z_][a-zA-Z0-9_]*)/', $text, $matches);
        $params = array_values(array_unique($matches[1] ?? []));
        sort($params);

        return $params;
    }
}
