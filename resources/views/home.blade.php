<x-layout :title="__('ui.home')">
    <x-banner-slider :banners="$banners ?? collect()" />
</x-layout>
