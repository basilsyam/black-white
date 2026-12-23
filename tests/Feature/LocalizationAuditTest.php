<?php

namespace Tests\Feature;

use Tests\TestCase;

class LocalizationAuditTest extends TestCase
{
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
}
