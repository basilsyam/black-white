<?php

namespace App\Models\Concerns;

trait HasLocalizedAttributes
{
    public function localized(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $locale = in_array($locale, ['ar', 'en', 'he'], true) ? $locale : 'ar';

        return $this->{"{$field}_{$locale}"}
            ?? $this->{"{$field}_ar"}
            ?? $this->{"{$field}_en"}
            ?? $this->{"{$field}_he"};
    }
}
