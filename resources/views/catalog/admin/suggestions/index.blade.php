<x-admin-layout>
    <div class="suggestion-page">
        <h2>{{ __('media.search_suggestions') }}</h2>
        <p class="suggestion-page__intro">{{ __('catalog.suggestions.intro') }}</p>

        @if ($errors->any())
            <div class="admin-note" role="alert">
                @foreach ($errors->all() as $message)
                    <span>{{ $message }}</span>
                @endforeach
            </div>
        @endif

        <form method="post" action="{{ route('admin.suggestions.limit') }}" class="admin-catalog-form suggestion-form" style="margin-block-end:1rem;">
            @csrf
            @method('PATCH')
            <label for="suggestions-limit">{{ __('catalog.suggestions.visible_limit') }}
                <input id="suggestions-limit" type="number" name="search_suggestions_limit" min="1" max="30"
                    value="{{ old('search_suggestions_limit', $suggestionsLimit ?? 12) }}" required>
            </label>
            <button type="submit" class="suggestion-submit">{{ __('catalog.save') }}</button>
        </form>

        <form method="post" action="{{ route('admin.suggestions.store') }}" class="admin-catalog-form suggestion-form"
            data-suggestion-form data-targets-url="{{ route('admin.suggestions.targets') }}"
            data-no-results="{{ __('catalog.suggestions.no_results') }}"
            data-search-error="{{ __('catalog.suggestions.search_error') }}"
            data-target-required="{{ __('catalog.suggestions.target_required') }}">
            @csrf
            <label for="suggestion-type">{{ __('catalog.suggestions.type') }}</label>
            <select id="suggestion-type" name="target_type" data-suggestion-type>
                @foreach (\App\Models\SearchSuggestion::TARGET_TYPES as $type)
                    <option value="{{ $type }}" @selected(old('target_type', 'keyword') === $type)>{{ __("catalog.suggestions.types.$type") }}</option>
                @endforeach
            </select>

            <div class="suggestion-target" data-suggestion-target @if(old('target_type', 'keyword') === 'keyword') hidden @endif>
                <label for="suggestion-select">{{ __('catalog.suggestions.select_target') }}</label>
                <select id="suggestion-select" data-suggestion-select data-selected-id="{{ old('target_id') }}">
                    <option value="">—</option>
                </select>
                <input type="hidden" name="target_id" value="{{ old('target_id') }}" data-suggestion-id>
            </div>

            <fieldset class="suggestion-terms">
                <legend>{{ __('catalog.suggestions.terms') }}</legend>
                <p class="suggestion-hint" data-suggestion-keyword-hint>{{ __('catalog.suggestions.keyword_hint') }}</p>
                <p class="suggestion-hint" data-suggestion-linked-hint hidden>{{ __('catalog.suggestions.linked_hint') }}</p>
                @foreach (['ar', 'en', 'he'] as $locale)
                    <label for="suggestion-term-{{ $locale }}">{{ __('catalog.name_'.$locale) }}
                        <input id="suggestion-term-{{ $locale }}" name="term_{{ $locale }}" dir="{{ $locale === 'en' ? 'ltr' : 'rtl' }}"
                            value="{{ old('term_'.$locale) }}" maxlength="160" required data-suggestion-term="{{ $locale }}">
                    </label>
                @endforeach
            </fieldset>

            <label class="suggestion-active"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', '1') == '1')> {{ __('catalog.suggestions.active') }}</label>
            <button type="submit" class="suggestion-submit">{{ __('catalog.create') }}</button>
        </form>

        <div class="admin-table-scroll suggestion-list">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('catalog.name_ar') }}</th>
                        <th>{{ __('catalog.name_en') }}</th>
                        <th>{{ __('catalog.name_he') }}</th>
                        <th>{{ __('catalog.suggestions.target') }}</th>
                        <th>{{ __('catalog.is_active') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($suggestions as $suggestion)
                        <tr>
                            <td dir="rtl">{{ $suggestion->term_ar }}</td>
                            <td dir="ltr">{{ $suggestion->term_en }}</td>
                            <td dir="rtl">{{ $suggestion->term_he }}</td>
                            <td>
                                {{ __("catalog.suggestions.types.{$suggestion->target_type}") }}
                                @if ($suggestion->target_type !== 'keyword')
                                    <span class="suggestion-list__target">{{ $targetLabels[$suggestion->target_type][$suggestion->target_id] ?? __('catalog.suggestions.missing_target') }}</span>
                                @endif
                            </td>
                            <td>{{ $suggestion->is_active ? '✓' : '—' }}</td>
                            <td>
                                <form method="post" action="{{ route('admin.suggestions.destroy', $suggestion) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">{{ __('media.delete') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">{{ __('catalog.suggestions.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $suggestions->links() }}
    </div>
</x-admin-layout>
