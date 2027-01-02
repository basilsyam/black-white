<?php

namespace App\Services;

use App\Models\ClassificationGroup;
use App\Models\ClassificationValue;
use App\Support\RequestSchema;
use Illuminate\Support\Str;

class ClassificationService
{
    /**
     * Resolve "Group:Value" (e.g. "Gender: Male", "الجنس: رجالي", "מגדר: גברים")
     * using alias-aware, case-insensitive lookup without creating duplicates.
     *
     * @return array{matched: bool, value: ?ClassificationValue, group: ?ClassificationGroup, suggestion: ?string, error: ?string}
     */
    public function resolvePair(string $raw): array
    {
        if (! RequestSchema::hasTable('classification_groups') || ! RequestSchema::hasTable('classification_values')) {
            return ['matched' => false, 'value' => null, 'group' => null, 'suggestion' => null, 'error' => 'schema_missing'];
        }

        $raw = trim($raw);
        if ($raw === '' || ! str_contains($raw, ':')) {
            return ['matched' => false, 'value' => null, 'group' => null, 'suggestion' => null, 'error' => 'invalid_format'];
        }

        [$groupRaw, $valueRaw] = array_map('trim', explode(':', $raw, 2));
        if ($groupRaw === '' || $valueRaw === '') {
            return ['matched' => false, 'value' => null, 'group' => null, 'suggestion' => null, 'error' => 'invalid_format'];
        }

        $group = $this->findGroupByToken($groupRaw);
        if ($group === null) {
            return [
                'matched' => false,
                'value' => null,
                'group' => null,
                'suggestion' => $this->suggestNearestGroup($groupRaw),
                'error' => 'group_not_found',
            ];
        }

        $value = $this->findValueInGroup($group, $valueRaw);
        if ($value === null) {
            return [
                'matched' => false,
                'value' => null,
                'group' => $group,
                'suggestion' => $this->suggestNearestValue($group, $valueRaw),
                'error' => 'value_not_found',
            ];
        }

        return ['matched' => true, 'value' => $value, 'group' => $group, 'suggestion' => null, 'error' => null];
    }

    public function findGroupByToken(string $token): ?ClassificationGroup
    {
        $needle = mb_strtolower(trim($token));
        $groups = ClassificationGroup::query()->get();

        foreach ($groups as $group) {
            $candidates = array_merge(
                [$group->code, $group->name_ar, $group->name_en, $group->name_he],
                is_array($group->aliases) ? $group->aliases : []
            );
            foreach ($candidates as $candidate) {
                if (is_string($candidate) && mb_strtolower(trim($candidate)) === $needle) {
                    return $group;
                }
            }
        }

        return null;
    }

    public function findValueInGroup(ClassificationGroup $group, string $token): ?ClassificationValue
    {
        $needle = mb_strtolower(trim($token));
        $values = $group->values()->get();

        foreach ($values as $value) {
            $candidates = array_merge(
                [$value->code, $value->name_ar, $value->name_en, $value->name_he],
                is_array($value->aliases) ? $value->aliases : []
            );
            foreach ($candidates as $candidate) {
                if (is_string($candidate) && mb_strtolower(trim($candidate)) === $needle) {
                    return $value;
                }
            }
        }

        return null;
    }

    public function createGroup(array $data): ClassificationGroup
    {
        $nameEn = trim((string) $data['name_en']);
        $code = trim((string) ($data['code'] ?? '')) ?: Str::slug($nameEn, '_');

        return ClassificationGroup::create([
            'code' => $code,
            'name_ar' => trim((string) ($data['name_ar'] ?? '')) ?: $nameEn,
            'name_en' => $nameEn,
            'name_he' => trim((string) ($data['name_he'] ?? '')) ?: $nameEn,
            'aliases' => array_values(array_filter(array_map('trim', (array) ($data['aliases'] ?? [])))),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_visible' => (bool) ($data['is_visible'] ?? true),
        ]);
    }

    public function createValue(ClassificationGroup $group, array $data): ClassificationValue
    {
        $nameEn = trim((string) $data['name_en']);
        $code = trim((string) ($data['code'] ?? '')) ?: Str::slug($nameEn, '_');

        return ClassificationValue::create([
            'group_id' => $group->id,
            'parent_id' => ! empty($data['parent_id']) ? (int) $data['parent_id'] : null,
            'code' => $code,
            'name_ar' => trim((string) ($data['name_ar'] ?? '')) ?: $nameEn,
            'name_en' => $nameEn,
            'name_he' => trim((string) ($data['name_he'] ?? '')) ?: $nameEn,
            'aliases' => array_values(array_filter(array_map('trim', (array) ($data['aliases'] ?? [])))),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_visible' => (bool) ($data['is_visible'] ?? true),
        ]);
    }

    private function suggestNearestGroup(string $token): ?string
    {
        $needle = mb_strtolower($token);
        $best = null;
        $bestScore = 0.0;

        foreach (ClassificationGroup::query()->get(['name_en', 'name_ar', 'name_he']) as $g) {
            foreach ([$g->name_en, $g->name_ar, $g->name_he] as $cand) {
                similar_text($needle, mb_strtolower((string) $cand), $pct);
                if ($pct >= 65 && $pct > $bestScore) {
                    $bestScore = $pct;
                    $best = (string) $cand;
                }
            }
        }

        return $best;
    }

    private function suggestNearestValue(ClassificationGroup $group, string $token): ?string
    {
        $needle = mb_strtolower($token);
        $best = null;
        $bestScore = 0.0;

        foreach ($group->values()->get(['name_en', 'name_ar', 'name_he']) as $v) {
            foreach ([$v->name_en, $v->name_ar, $v->name_he] as $cand) {
                similar_text($needle, mb_strtolower((string) $cand), $pct);
                if ($pct >= 65 && $pct > $bestScore) {
                    $bestScore = $pct;
                    $best = (string) $cand;
                }
            }
        }

        return $best;
    }
}
