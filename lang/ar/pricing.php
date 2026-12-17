<?php

return [
    'offers' => 'العروض والخصومات',
    'offer_history' => 'سجل تغييرات الأسعار والعروض',
    'highest_discount' => 'أعلى خصم',
    'saved' => 'تم حفظ العرض بنجاح.',
    'stopped_notice' => 'تم إيقاف العرض بنجاح.',
    'stale_update' => 'تم تعديل هذا السجل من مستخدم آخر. يرجى التحديث والمحاولة مجدداً.',
    'audience_required' => 'يجب تفعيل العرض لجمهور التجزئة أو الجملة على الأقل.',
    'invalid_percentage' => 'نسبة الخصم يجب أن تكون أكبر من 0% ولا تتجاوز 100%.',
    'invalid_fixed_price' => 'السعر الترويجي الثابت يجب أن يكون أكبر من صفر.',
    'fixed_price_exceeds_base' => 'السعر الترويجي الثابت للمنتج (:sku) يتجاوز السعر الأساسي (:base ₪).',
    'fixed_offer_exceeds_new_base' => 'العرض الثابت ":offer" (:promo ₪) يتجاوز السعر الأساسي الجديد (:base ₪). يرجى تعديل العرض أو إيقافه.',
    'collection_type' => 'تصنيف العرض',
    'scope_type' => 'نطاق الاستهداف',
    'retail_offer' => 'عرض التجزئة (Retail)',
    'wholesale_offer' => 'عرض الجملة (Wholesale)',
    'method' => 'طريقة الخصم',
    'amount' => 'القيمة (نسبة % أو سعر ثابت ₪)',
    'stop' => 'إيقاف العرض',
    'methods' => [
        'percentage' => 'نسبة مئوية (%)',
        'fixed_price' => 'سعر ترويجي ثابت (₪)',
    ],
    'collections' => [
        'offer' => 'عروض عامة',
        'daily_offer' => 'العروض اليومية',
        'promotional' => 'مجموعة ترويجية',
    ],
    'scopes' => [
        'all' => 'كامل الكتالوج',
        'product_types' => 'أنواع منتجات محددة',
        'categories' => 'فئات محددة',
        'brands' => 'علامات تجارية محددة',
        'products' => 'منتجات محددة',
        'variants' => 'خيارات (Variants) محددة',
    ],
];
