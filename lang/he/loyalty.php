<?php

return [
    'my_points' => 'הנקודות שלי',
    'nav_title' => 'נקודות נאמנות',
    'admin_subtitle' => 'ניהול יתרות נקודות נאמנות, יומן תנועות, הגדרות ודוחות.',
    'summary_label' => 'סיכום נקודות נאמנות',
    'actor_system' => 'מערכת',

    'customer' => [
        'subtitle' => 'עקבו אחר יתרת הנקודות והתנועות עבור הזמנות שאושרו ושולמו במלואן.',
        'earn_notice' => 'צוברים נקודה אחת על כל :rate ₪ מערך המוצרים הזכאים לאחר הנחות, מבצעים וקופונים (ללא דמי משלוח), לאחר אישור ההזמנה ותשלום מלא.',
        'pending_settlement_notice' => 'קיימות :points נקודות בהסדרה עקב החזר או ביטול קודם, והן יקוזזו אוטומטית מצבירות עתידיות.',
    ],

    'kpi' => [
        'total_balance' => 'יתרה במחזור',
        'accounts_count' => 'חשבונות',
        'total_earned' => 'סה״כ נצברו',
        'total_reversed' => 'סה״כ בוטלו',
        'pending_settlement' => 'ממתין להסדרה',
    ],

    'tabs' => [
        'balances' => 'יתרות',
        'ledger' => 'יומן תנועות',
        'reports' => 'דוחות וייצוא',
        'settings' => 'הגדרות',
    ],

    'fields' => [
        'account_name' => 'חשבון',
        'username' => 'שם משתמש',
        'phone' => 'טלפון',
        'audience' => 'קהל יעד',
        'current_balance' => 'יתרה נוכחית',
        'total_earned' => 'סה״כ נצברו',
        'total_used' => 'סה״כ נוצלו',
        'total_reversed' => 'סה״כ בוטלו',
        'pending_settlement' => 'ממתין להסדרה',
        'date' => 'תאריך',
        'date_from' => 'מתאריך',
        'date_to' => 'עד תאריך',
        'movement_type' => 'סוג תנועה',
        'operation_type' => 'סוג פעולה',
        'points' => 'נקודות',
        'balance_after' => 'יתרה אחרי',
        'reference' => 'אסמכתא',
        'reason' => 'סיבה',
        'actor' => 'מבצע',
        'action' => 'פעולה',
    ],

    'audiences' => [
        'retail' => 'לקוח קמעונאי',
        'wholesale' => 'סוחר סיטונאי',
    ],

    'movement_types' => [
        'earn' => 'צבירה מהזמנה',
        'manual_add' => 'הוספה ידנית',
        'manual_deduct' => 'ניכוי ידני',
        'refund_reversal' => 'ביטול עקב החזר',
        'cancellation_reversal' => 'ביטול עקב ביטול הזמנה',
        'order_edit_add' => 'עריכת הזמנה (הוספה)',
        'order_edit_reversal' => 'עריכת הזמנה (ניכוי)',
        'settlement_recoupment' => 'קיזוז הסדרה',
    ],

    'period_actions' => [
        'enabled' => 'הפעלת מערכת',
        'disabled' => 'השבתת מערכת',
        'visibility_changed' => 'עדכון הגדרות נראות',
    ],

    'placeholders' => [
        'search' => 'חיפוש לפי שם, טלפון או מספר הזמנה...',
        'points' => 'הזינו מספר נקודות שלם',
        'reason' => 'הזינו סיבה מחייבת...',
    ],

    'actions' => [
        'adjust' => 'עדכון נקודות',
        'add_points' => 'הוספת נקודות',
        'deduct_points' => 'ניכוי נקודות',
        'export_excel' => 'ייצוא דוח Excel',
        'manage_in_loyalty' => 'ניהול בנקודות נאמנות',
    ],

    'messages' => [
        'adjusted' => 'יתרת הנקודות עודכנה ותועדה בהצלחה.',
        'settings_saved' => 'הגדרות נקודות הנאמנות נשמרו בהצלחה.',
        'confirm_deduct' => 'האם לנכות נקודות מחשבון זה?',
    ],

    'validation' => [
        'points_positive' => 'מספר הנקודות חייב להיות מספר שלם גדול מאפס.',
        'reason_required' => 'יש להזין סיבה לעדכון.',
        'ineligible_account' => 'חשבון זה אינו זכאי לנקודות נאמנות.',
        'insufficient_balance' => 'היתרה הנוכחית (:balance) אינה מספיקה לניכוי זה.',
    ],

    'reasons' => [
        'order_earned' => 'נקודות שנצברו להזמנה :order',
        'order_canceled' => 'ביטול נקודות עקב ביטול הזמנה :order',
        'order_refunded' => 'ביטול נקודות עקב החזר :ref להזמנה :order',
        'order_edited_add' => 'תוספת נקודות לאחר עריכת הזמנה :order',
        'order_edited_deduct' => 'הפחתת נקודות לאחר עריכת הזמנה :order',
    ],

    'ledger' => [
        'title' => 'יומן תנועות נקודות',
        'empty' => 'טרם נרשמו תנועות נקודות.',
    ],

    'balances' => [
        'empty' => 'לא נמצאו חשבונות תואמים.',
    ],

    'reports' => [
        'title' => 'דוחות נקודות נאמנות',
        'subtitle' => 'ייצוא יתרות ותנועות לקובץ Excel ללא השפעה על תבניות מוצרים.',
        'summary_note' => 'יתרה במחזור: :balance נק׳ · סה״כ נצברו: :earned · סה״כ בוטלו: :reversed.',
    ],

    'settings' => [
        'title' => 'הגדרות מערכת הנקודות',
        'enabled_label' => 'הפעלת צבירת נקודות נאמנות',
        'enabled_hint' => 'בעת ההפעלה, רק הזמנות שנוצרו מתאריך ההפעלה ואילך צוברות נקודות.',
        'activated_at' => 'תאריך הפעלה ראשון: :date',
        'show_retail_label' => 'הצגת נקודות ללקוחות קמעונאיים',
        'show_wholesale_label' => 'הצגת נקודות לסוחרים מאושרים',
        'visibility_hint' => 'נראות אינה תלויה בצבירה; הנקודות ממשיכות להיצבר ברקע כשהמערכת פעילה.',
        'period_logs_title' => 'יומן שינויי מערכת ונראות',
    ],

    'export' => [
        'balances_sheet' => 'יתרות',
        'ledger_sheet' => 'תנועות',
    ],

    'common' => [
        'close' => 'סגירה',
        'cancel' => 'ביטול',
        'save' => 'שמירה',
        'search' => 'חיפוש',
        'actions' => 'פעולות',
        'yes' => 'כן',
        'no' => 'לא',
    ],
];
