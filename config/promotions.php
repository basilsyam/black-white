<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Storefront Promotional Offers Visibility (OFFERS 02)
    |--------------------------------------------------------------------------
    |
    | Controls whether the public promotional offers section, navigation links,
    | and storefront pages (/promotional-offers) are exposed to visitors and
    | approved merchants. Set PROMOTIONAL_OFFERS_STOREFRONT_ENABLED=false in
    | production if you wish to keep these pages hidden until OFFERS 03 lands.
    |
    */
    'storefront_enabled' => (bool) env('PROMOTIONAL_OFFERS_STOREFRONT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Cart & Checkout Offer Calculation (OFFERS 03)
    |--------------------------------------------------------------------------
    |
    | Remains disabled during OFFERS 02. Automatic cart/order pricing, gift
    | selection, usage reservation, and stock deduction belong to OFFERS 03.
    |
    */
    'cart_calculation_enabled' => (bool) env('PROMOTIONAL_OFFERS_CART_ENABLED', true),
];
