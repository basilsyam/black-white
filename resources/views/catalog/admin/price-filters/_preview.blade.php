<div class="f10-filters" style="display:flex; flex-wrap:wrap; gap:.6rem;">
    @forelse($filters->where('is_active', true) as $active)
        <div class="f10-filter-btn" style="padding:.6rem 1rem; border-radius:.65rem; border:1px solid var(--admin-border,#dfd9cc); font-weight:700;" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
            <bdi>{{ $active->displayLabel() }}</bdi>
        </div>
    @empty
        <span class="admin-note">{{ __('cu04.empty') }}</span>
    @endforelse
</div>
