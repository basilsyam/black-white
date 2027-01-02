<?php

return [
    'my_points' => 'نقاطي',
    'nav_title' => 'نقاط الولاء',
    'admin_subtitle' => 'إدارة أرصدة نقاط الولاء وسجل الحركات والإعدادات والتقارير.',
    'summary_label' => 'ملخص نقاط الولاء',
    'actor_system' => 'النظام',

    'customer' => [
        'subtitle' => 'تابع رصيد نقاطك وسجل الحركات المرتبط بطلباتك المؤكدة والمدفوعة بالكامل.',
        'earn_notice' => 'تُحتسب نقطة واحدة لكل :rate شيكل من قيمة المنتجات المؤهلة بعد الخصومات والعروض والكوبونات (باستثناء رسوم التوصيل)، وذلك عند تأكيد الطلب ودفع قيمته بالكامل.',
        'pending_settlement_notice' => 'يوجد :points نقطة قيد التسوية نتيجة استرداد أو إلغاء سابق، وسيتم خصمها تلقائيًا من النقاط المكتسبة مستقبلًا.',
    ],

    'kpi' => [
        'total_balance' => 'إجمالي النقاط المتداولة',
        'accounts_count' => 'عدد الحسابات',
        'total_earned' => 'إجمالي المكتسب',
        'total_reversed' => 'إجمالي المعكوس',
        'pending_settlement' => 'نقاط قيد التسوية',
    ],

    'tabs' => [
        'balances' => 'الأرصدة',
        'ledger' => 'سجل الحركات',
        'reports' => 'التقارير والتصدير',
        'settings' => 'الإعدادات',
    ],

    'fields' => [
        'account_name' => 'الحساب',
        'username' => 'اسم المستخدم',
        'phone' => 'الهاتف',
        'audience' => 'الفئة',
        'current_balance' => 'الرصيد الحالي',
        'total_earned' => 'إجمالي المكتسب',
        'total_used' => 'إجمالي المستخدم',
        'total_reversed' => 'إجمالي المعكوس',
        'pending_settlement' => 'قيد التسوية',
        'date' => 'التاريخ',
        'date_from' => 'من تاريخ',
        'date_to' => 'إلى تاريخ',
        'movement_type' => 'نوع الحركة',
        'operation_type' => 'نوع العملية',
        'points' => 'النقاط',
        'balance_after' => 'الرصيد بعد الحركة',
        'reference' => 'المرجع',
        'reason' => 'السبب',
        'actor' => 'المنفذ',
        'action' => 'الإجراء',
    ],

    'audiences' => [
        'retail' => 'زبون تجزئة',
        'wholesale' => 'تاجر جملة',
    ],

    'movement_types' => [
        'earn' => 'اكتساب من طلب',
        'manual_add' => 'إضافة يدوية',
        'manual_deduct' => 'خصم يدوي',
        'refund_reversal' => 'عكس بسبب استرداد',
        'cancellation_reversal' => 'عكس بسبب إلغاء طلب',
        'order_edit_add' => 'تعديل طلب (إضافة)',
        'order_edit_reversal' => 'تعديل طلب (خصم)',
        'settlement_recoupment' => 'تسوية رصيد معلق',
    ],

    'period_actions' => [
        'enabled' => 'تفعيل النظام',
        'disabled' => 'إيقاف النظام',
        'visibility_changed' => 'تحديث إعدادات الظهور',
    ],

    'placeholders' => [
        'search' => 'ابحث بالاسم أو الهاتف أو رقم الطلب...',
        'points' => 'أدخل عدد النقاط الصحيح',
        'reason' => 'اكتب سبب التعديل الإلزامي...',
    ],

    'actions' => [
        'adjust' => 'تعديل النقاط',
        'add_points' => 'إضافة نقاط',
        'deduct_points' => 'خصم نقاط',
        'export_excel' => 'تصدير تقرير Excel',
        'manage_in_loyalty' => 'إدارة في نقاط الولاء',
    ],

    'messages' => [
        'adjusted' => 'تم تحديث رصيد النقاط وتسجيل الحركة بنجاح.',
        'settings_saved' => 'تم حفظ إعدادات نقاط الولاء بنجاح.',
        'confirm_deduct' => 'هل أنت متأكد من خصم النقاط من هذا الحساب؟',
    ],

    'validation' => [
        'points_positive' => 'يجب أن يكون عدد النقاط رقمًا صحيحًا أكبر من صفر.',
        'reason_required' => 'يرجى إدخال سبب التعديل.',
        'ineligible_account' => 'هذا الحساب غير مؤهل لنظام نقاط الولاء.',
        'insufficient_balance' => 'الرصيد الحالي (:balance) غير كافٍ للخصم المطلوب.',
    ],

    'reasons' => [
        'order_earned' => 'نقاط مكتسبة للطلب رقم :order',
        'order_canceled' => 'عكس نقاط لإلغاء الطلب رقم :order',
        'order_refunded' => 'عكس نقاط للاسترداد :ref للطلب :order',
        'order_edited_add' => 'زيادة نقاط بعد تعديل الطلب :order',
        'order_edited_deduct' => 'تخفيض نقاط بعد تعديل الطلب :order',
    ],

    'ledger' => [
        'title' => 'سجل حركات النقاط',
        'empty' => 'لا توجد حركات نقاط مسجلة حتى الآن.',
    ],

    'balances' => [
        'empty' => 'لا توجد حسابات نقاط مطابقة للبحث.',
    ],

    'reports' => [
        'title' => 'تقارير نقاط الولاء',
        'subtitle' => 'تصدير الأرصدة وسجل الحركات إلى ملف Excel دون التأثير على قوالب المنتجات.',
        'summary_note' => 'إجمالي الرصيد المتداول: :balance نقطة · إجمالي المكتسب: :earned · إجمالي المعكوس: :reversed.',
    ],

    'settings' => [
        'title' => 'إعدادات نظام نقاط الولاء',
        'enabled_label' => 'تفعيل احتساب نقاط الولاء',
        'enabled_hint' => 'عند التفعيل، تُحتسب النقاط للطلبات الجديدة المنشأة بعد تاريخ التفعيل فقط.',
        'activated_at' => 'تاريخ التفعيل الأول: :date',
        'show_retail_label' => 'إظهار النقاط لزبائن التجزئة',
        'show_wholesale_label' => 'إظهار النقاط للتجار المعتمدين',
        'visibility_hint' => 'خيار الظهور مستقل عن الاحتساب؛ يستمر الاحتساب في الخلفية عند تفعيل النظام.',
        'period_logs_title' => 'سجل تغييرات النظام والظهور',
    ],

    'export' => [
        'balances_sheet' => 'الأرصدة',
        'ledger_sheet' => 'سجل الحركات',
    ],

    'common' => [
        'close' => 'إغلاق',
        'cancel' => 'إلغاء',
        'save' => 'حفظ',
        'search' => 'بحث',
        'actions' => 'الإجراءات',
        'yes' => 'نعم',
        'no' => 'لا',
    ],
];
