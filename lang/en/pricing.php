<?php

return [
    'offers' => 'Offers & Discounts',
    'offer_history' => 'Pricing & Offer Audit History',
    'highest_discount' => 'Highest Discount',
    'saved' => 'Offer saved successfully.',
    'stopped_notice' => 'Offer stopped successfully.',
    'stale_update' => 'This record was modified by another user. Refresh and try again.',
    'audience_required' => 'Enable the offer for retail or wholesale (or both).',
    'invalid_percentage' => 'Percentage discount must be greater than 0% and at most 100%.',
    'invalid_fixed_price' => 'Fixed promotional price must be greater than zero.',
    'fixed_price_exceeds_base' => 'Fixed promotional price for (:sku) exceeds its base price (:base ILS).',
    'fixed_offer_exceeds_new_base' => 'Active fixed offer ":offer" (:promo ILS) exceeds the new base price (:base ILS). Please confirm deactivation or adjust the offer.',
    'collection_type' => 'Offer Collection',
    'scope_type' => 'Target Scope',
    'retail_offer' => 'Retail Offer',
    'wholesale_offer' => 'Wholesale Offer',
    'method' => 'Discount Method',
    'amount' => 'Value (% or Fixed Price ILS)',
    'stop' => 'Stop Offer',
    'methods' => [
        'percentage' => 'Percentage (%)',
        'fixed_price' => 'Fixed Promotional Price (ILS)',
    ],
    'collections' => [
        'offer' => 'All Offers',
        'daily_offer' => 'Daily Offers',
        'promotional' => 'Promotional Collection',
    ],
    'scopes' => [
        'all' => 'Entire Catalog',
        'product_types' => 'Selected Product Types',
        'categories' => 'Selected Categories',
        'brands' => 'Selected Brands',
        'products' => 'Selected Products',
        'variants' => 'Selected Variants',
    ],
];
