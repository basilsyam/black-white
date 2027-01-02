@props(['label' => null])
<div class="bw-table-wrap">
    <table {{ $attributes->merge(['class' => 'bw-table']) }} @if($label) aria-label="{{ $label }}" @endif>
        @isset($head)
            <thead>{{ $head }}</thead>
            <tbody>{{ $slot }}</tbody>
        @else
            {{ $slot }}
        @endisset
    </table>
</div>
