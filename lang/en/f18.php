<?php

return [
    'wholesale_unavailable' => 'Not available for wholesale',
    'approved_badge' => 'Approved merchant',
    'business_summary' => 'Business details',
    'wholesale_submitted_total' => 'Submitted wholesale order total',
    'minimum' => [
        'title' => 'Wholesale minimum order',
        'basis_note' => 'Calculated on eligible net merchandise subtotal after discounts and coupons, excluding delivery fees.',
        'current' => 'Qualifying subtotal',
        'threshold' => 'Minimum required',
        'remaining' => 'Remaining to reach minimum',
        'reached' => 'Wholesale minimum reached. You can proceed to checkout.',
        'below_error' => 'The minimum wholesale order is :minimum ILS. Remaining amount needed: :remaining ILS.',
        'continue_shopping' => 'Continue shopping to reach minimum',
    ],
    'settings' => [
        'nav_title' => 'Wholesale settings',
        'title' => 'Wholesale settings',
        'subtitle' => 'Configure the minimum monetary wholesale order value and review variants missing wholesale prices (Admin only).',
        'enable_label' => 'Enable minimum monetary order for wholesale checkout',
        'min_amount_label' => 'Minimum wholesale order value (ILS)',
        'save_btn' => 'Save wholesale settings',
        'saved' => 'Wholesale settings updated.',
        'invalid_amount' => 'Please enter a valid positive monetary amount when enabled.',
        'unpriced_title' => 'Active variants without wholesale price',
        'unpriced_empty' => 'All active variants have a configured wholesale price.',
        'edit_product' => 'Edit product',
    ],
];
