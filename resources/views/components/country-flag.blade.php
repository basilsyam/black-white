@props(['country'])
<svg class="country-flag" width="24" height="16" viewBox="0 0 24 16" aria-hidden="true" focusable="false">
    @if(($country ?? null) === 'EG')
        <path fill="#ce1126" d="M0 0h24v5.34H0z"/><path fill="#fff" d="M0 5.33h24v5.34H0z"/><path fill="#000" d="M0 10.66h24V16H0z"/>
        <path fill="#c09300" d="m12 6-1 1-2-.5 1 3 2 1 2-1 1-3-2 .5-1-1Zm-.5 1.5h1v2h-1z"/>
    @else
        <path fill="#000" d="M0 0h24v5.34H0z"/><path fill="#fff" d="M0 5.33h24v5.34H0z"/><path fill="#009736" d="M0 10.66h24V16H0z"/><path fill="#ed2e38" d="m0 0 9 8-9 8z"/>
    @endif
</svg>
