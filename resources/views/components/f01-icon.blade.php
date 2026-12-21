@props(['name'])
<svg class="f01-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('search')<circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>@break
        @case('cart')<path d="M5 7h14l1 14H4L5 7Z M8 8V6a4 4 0 0 1 8 0v2"/>@break
        @case('wishlist')<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z"/>@break
        @case('account')<circle cx="12" cy="7" r="4"/><path d="M3 21v-2a9 7 0 0 1 18 0v2Z"/>@break
        @case('menu')<path d="M3 5h18M3 12h18M3 19h18"/>@break
        @case('close')<path d="m5 5 14 14M19 5 5 19"/>@break
        @case('theme')<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18Z" fill="currentColor"/>@break
        @case('globe')<circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18M5 7h14M5 17h14"/>@break
        @default <path d="m7 10 5 5 5-5"/>
    @endswitch
</svg>
