<div class="f10-filters" style="--f10-count: {{ max(1, $filters->where('is_active', true)->count()) }}">
    @foreach($filters->where('is_active', true) as $active)
        <div class="f10-filter-btn" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $active->displayLabel() }}</div>
    @endforeach
</div>
