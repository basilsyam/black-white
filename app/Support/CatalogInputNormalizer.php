<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CatalogInputNormalizer
{
    /**
     * Auto-fill blank localized names from the first provided language,
     * auto-generate blank localized slugs (ensuring uniqueness),
     * and auto-generate blank internal_code (ensuring uniqueness).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalizeLocalizedRecord(
        array $input,
        string $table,
        string $codePrefix,
        ?int $ignoreId = null
    ): array {
        $locales = ['en', 'ar', 'he'];
        $primaryName = null;

        foreach ($locales as $loc) {
            $candidate = trim((string) ($input["name_{$loc}"] ?? ''));
            if ($candidate !== '') {
                $primaryName = $candidate;
                break;
            }
        }

        $merged = [];

        if ($primaryName !== null) {
            foreach ($locales as $loc) {
                $val = trim((string) ($input["name_{$loc}"] ?? ''));
                $merged["name_{$loc}"] = $val !== '' ? $val : $primaryName;
            }

            $rawCode = trim((string) ($input['internal_code'] ?? ''));
            if ($rawCode === '' && $ignoreId !== null) {
                $rawCode = (string) DB::table($table)->where('id', $ignoreId)->value('internal_code');
            }
            $merged['internal_code'] = $rawCode !== ''
                ? $rawCode
                : self::uniqueInternalCode($table, $codePrefix, (string) ($merged['name_en'] ?? $primaryName), $ignoreId);

            $rawEnSlug = trim((string) ($input['slug_en'] ?? ''));
            $englishSource = $rawEnSlug !== ''
                ? $rawEnSlug
                : (trim((string) ($input['name_en'] ?? '')) !== '' ? trim((string) $input['name_en']) : $primaryName);

            $merged['slug_en'] = self::uniqueSlug($table, 'slug_en', $englishSource, $ignoreId, $codePrefix);

            foreach (['ar', 'he'] as $loc) {
                $rawSlug = trim((string) ($input["slug_{$loc}"] ?? ''));
                $source = $rawSlug !== '' ? $rawSlug : $merged['slug_en'];
                $merged["slug_{$loc}"] = self::uniqueSlug($table, "slug_{$loc}", $source, $ignoreId, $codePrefix);
            }
        }

        return $merged;
    }

    /**
     * Auto-fill blank variant labels from the first filled label and auto-generate blank SKUs.
     *
     * @param  array<int, mixed>  $variants
     * @return array<int, mixed>
     */
    public static function normalizeVariants(array $variants, string $baseCode, ?int $replayId = null): array
    {
        $prefix = preg_replace('/[^A-Z0-9-]+/', '', Str::upper($baseCode)) ?: 'SKU';
        $generated = [];

        foreach ($variants as $idx => $variant) {
            if (! is_array($variant)) {
                continue;
            }
            $primaryLabel = null;
            foreach (['ar', 'en', 'he'] as $loc) {
                $candidate = trim((string) ($variant["label_{$loc}"] ?? ''));
                if ($candidate !== '') {
                    $primaryLabel = $candidate;
                    break;
                }
            }
            if ($primaryLabel !== null) {
                foreach (['ar', 'en', 'he'] as $loc) {
                    $val = trim((string) ($variant["label_{$loc}"] ?? ''));
                    $variants[$idx]["label_{$loc}"] = $val !== '' ? $val : $primaryLabel;
                }
            }
            $sku = trim((string) ($variant['sku'] ?? ''));
            if ($sku === '' && $primaryLabel !== null) {
                $asciiLabel = preg_replace('/[^A-Z0-9]+/', '', Str::upper(Str::ascii($primaryLabel))) ?: (string) ($idx + 1);
                $candidateSku = Str::limit("{$prefix}-{$asciiLabel}", 70, '');
                $generated[$idx] = $candidateSku;
            }
        }

        // Check all generated candidates together. Keep the database's own collation
        // for suffix collisions and the request's final unique validation.
        if ($generated !== []) {
            $taken = DB::table('product_variants')
                ->when($replayId !== null, fn ($query) => $query->where('product_id', '!=', $replayId))
                ->whereIn('sku', array_values($generated))
                ->pluck('sku')->mapWithKeys(fn ($sku) => [strtoupper($sku) => true])->all();
            foreach ($generated as $idx => $base) {
                $sku = $base;
                if (isset($taken[$base])) {
                    $suffix = 1;
                    do {
                        $sku = $base.'-'.(++$suffix);
                    } while (DB::table('product_variants')->where('sku', $sku)
                        ->when($replayId !== null, fn ($query) => $query->where('product_id', '!=', $replayId))
                        ->exists());
                }
                $variants[$idx]['sku'] = $sku;
            }
        }

        return $variants;
    }

    public static function slugify(string $value, string $fallbackPrefix = 'item'): string
    {
        $ascii = Str::ascii(str_replace('&', ' and ', $value));
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)) ?? '';
        $slug = trim($slug, '-');

        if ($slug !== '') {
            return substr($slug, 0, 160);
        }

        $prefix = preg_replace('/[^a-z0-9]+/', '', strtolower($fallbackPrefix)) ?: 'item';

        return $prefix.'-'.strtolower(Str::random(6));
    }

    private static function uniqueSlug(
        string $table,
        string $column,
        string $source,
        ?int $ignoreId,
        string $fallbackPrefix = 'item'
    ): string {
        $base = self::slugify($source, $fallbackPrefix);
        $candidate = $base;
        $counter = 1;

        while (self::existsInTable($table, $column, $candidate, $ignoreId)) {
            $counter++;
            $candidate = substr($base, 0, 150).'-'.$counter;
        }

        return $candidate;
    }

    private static function uniqueInternalCode(string $table, string $prefix, string $source, ?int $ignoreId): string
    {
        $ascii = preg_replace('/[^A-Z0-9]+/', '-', Str::upper(Str::ascii($source))) ?? '';
        $ascii = trim($ascii, '-');
        $core = $ascii !== '' ? substr($ascii, 0, 24) : strtoupper(Str::random(6));
        $base = "{$prefix}-{$core}";
        $candidate = $base;
        $counter = 1;

        while (self::existsInTable($table, 'internal_code', $candidate, $ignoreId)) {
            $counter++;
            $candidate = "{$base}-{$counter}";
        }

        return $candidate;
    }

    private static function existsInTable(string $table, string $column, string $value, ?int $ignoreId): bool
    {
        $query = DB::table($table)->where($column, $value);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }
}
