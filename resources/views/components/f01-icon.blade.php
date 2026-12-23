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
        @case('home')<path d="M3 11 12 3l9 8"/><path d="M5 10v10h14V10M9 20v-6h6v6"/>@break
        @case('products')<path d="M4 7 12 3l8 4-8 4-8-4Z"/><path d="M4 7v10l8 4 8-4V7M12 11v10"/>@break
        @case('perfumes')<path d="M8 3h8v4H8zM7 7h10l2 14H5L7 7Z"/><path d="M9 12h6M10 16h4"/>@break
        @case('bakhoor')<path d="M6 20h12M8 20l1-9h6l1 9M10 11c0-3 2-4 2-8 3 3 3 6 0 8M7 8c-2 2-2 4 0 5M17 8c2 2 2 4 0 5"/>@break
        @case('gift')<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M8 8c-2 0-3-1-3-3 0-1.5 1-2 2-2 2 0 5 5 5 5M16 8c2 0 3-1 3-3 0-1.5-1-2-2-2-2 0-5 5-5 5"/>@break
        @case('offers')<path d="M20 13 13 20l-9-9V4h7l9 9Z"/><circle cx="8" cy="9" r="1.5"/>@break
        @case('whatsapp')<path d="M21 11.5a9 9 0 0 1-13.3 7.9L3 21l1.6-4.6A9 9 0 1 1 21 11.5Z"/><path d="M8 8.5c.6 4 2.5 5.9 6.5 6.5l1-1.5-2-1-1 1c-1.5-.7-2.3-1.5-3-3l1-1-1-2-1.5 1Z"/>@break
        @case('instagram')<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>@break
        @case('facebook')<path d="M14 22v-8h3l.5-4H14V7.5c0-1.2.4-2 2.1-2H18V2.2c-.4-.1-1.7-.2-3-.2-3 0-5 1.8-5 5.1V10H7v4h3v8"/>@break
        @default <path d="m7 10 5 5 5-5"/>
    @endswitch
</svg>
