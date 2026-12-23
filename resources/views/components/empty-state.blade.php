@props(['title', 'body' => null, 'ctaLabel' => null, 'ctaUrl' => null])
<div class="f19-empty" role="status">
    <div class="f19-empty-icon" aria-hidden="true">{{ $slot }}</div>
    <h2>{{ $title }}</h2>
    @if ($body)<p>{{ $body }}</p>@endif
    @if ($ctaLabel && $ctaUrl)
        <a class="f15-btn-primary" href="{{ $ctaUrl }}">{{ $ctaLabel }}</a>
    @endif
</div>
