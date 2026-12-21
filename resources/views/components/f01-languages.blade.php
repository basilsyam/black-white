@props(['seo'])
<?php $currentLocale = \Illuminate\Support\Facades\App::getLocale(); ?>
<div class="f01-list">
    @foreach(['ar', 'en', 'he'] as $code)
        @if($seo && isset($seo['alternates'][$code]))
            <?php
                $altParts = parse_url($seo['alternates'][$code]);
                $altHref = ($altParts['path'] ?? '/').(!empty($altParts['query']) ? '?'.$altParts['query'] : '');
            ?>
            <a href="{{ $altHref }}" lang="{{ $code }}"<?php if ($currentLocale === $code) echo ' aria-current="true"'; ?>>{{ __('f01.languages.'.$code) }}<?php if ($currentLocale === $code) echo ' <span aria-hidden="true">✓</span>'; ?></a>
        @else
            <form method="post" action="{{ route('locale.update') }}">@csrf<button name="locale" value="{{ $code }}" lang="{{ $code }}"<?php if ($currentLocale === $code) echo ' aria-current="true"'; ?>>{{ __('f01.languages.'.$code) }}<?php if ($currentLocale === $code) echo ' <span aria-hidden="true">✓</span>'; ?></button></form>
        @endif
    @endforeach
</div>
