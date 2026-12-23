@props(['count' => 6])
<div class="f19-skeleton-grid" aria-hidden="true" data-f19-skeleton>
    @for ($i = 0; $i < $count; $i++)
        <div class="f19-skeleton-card">
            <div class="f19-sk f19-sk-img"></div>
            <div class="f19-sk f19-sk-line"></div>
            <div class="f19-sk f19-sk-line is-short"></div>
            <div class="f19-sk f19-sk-btn"></div>
        </div>
    @endfor
</div>
