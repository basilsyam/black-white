<?php

return [
    'my_points' => 'My Points',
    'nav_title' => 'Loyalty Points',
    'admin_subtitle' => 'Manage customer and merchant loyalty balances, immutable ledger, settings, and exports.',
    'summary_label' => 'Loyalty points summary',
    'actor_system' => 'System',

    'customer' => [
        'subtitle' => 'Track your loyalty points balance and movements for confirmed and fully paid orders.',
        'earn_notice' => 'Earn 1 point for every :rate ILS of eligible merchandise after discounts, offers, and coupons (excluding delivery fees) once your order is confirmed and fully paid.',
        'pending_settlement_notice' => 'You have :points points pending settlement from a previous refund or cancellation, which will be recouped from future earned points.',
    ],

    'kpi' => [
        'total_balance' => 'Circulating Balance',
        'accounts_count' => 'Accounts',
        'total_earned' => 'Total Earned',
        'total_reversed' => 'Total Reversed',
        'pending_settlement' => 'Pending Settlement',
    ],

    'tabs' => [
        'balances' => 'Balances',
        'ledger' => 'Movements Ledger',
        'reports' => 'Reports & Export',
        'settings' => 'Settings',
    ],

    'fields' => [
        'account_name' => 'Account',
        'username' => 'Username',
        'phone' => 'Phone',
        'audience' => 'Audience',
        'current_balance' => 'Current Balance',
        'total_earned' => 'Total Earned',
        'total_used' => 'Total Used',
        'total_reversed' => 'Total Reversed',
        'pending_settlement' => 'Pending Settlement',
        'date' => 'Date',
        'date_from' => 'From Date',
        'date_to' => 'To Date',
        'movement_type' => 'Movement Type',
        'operation_type' => 'Operation',
        'points' => 'Points',
        'balance_after' => 'Balance After',
        'reference' => 'Reference',
        'reason' => 'Reason',
        'actor' => 'Actor',
        'action' => 'Action',
    ],

    'audiences' => [
        'retail' => 'Retail Customer',
        'wholesale' => 'Wholesale Merchant',
    ],

    'movement_types' => [
        'earn' => 'Order Earned',
        'manual_add' => 'Manual Addition',
        'manual_deduct' => 'Manual Deduction',
        'refund_reversal' => 'Refund Reversal',
        'cancellation_reversal' => 'Cancellation Reversal',
        'order_edit_add' => 'Order Edit (Added)',
        'order_edit_reversal' => 'Order Edit (Deducted)',
        'settlement_recoupment' => 'Settlement Recoupment',
    ],

    'period_actions' => [
        'enabled' => 'System Enabled',
        'disabled' => 'System Disabled',
        'visibility_changed' => 'Visibility Updated',
    ],

    'placeholders' => [
        'search' => 'Search by name, phone, or order number...',
        'points' => 'Enter integer points',
        'reason' => 'Enter mandatory reason...',
    ],

    'actions' => [
        'adjust' => 'Adjust Points',
        'add_points' => 'Add Points',
        'deduct_points' => 'Deduct Points',
        'export_excel' => 'Export Excel Report',
        'manage_in_loyalty' => 'Manage in Loyalty',
    ],

    'messages' => [
        'adjusted' => 'Loyalty balance updated and recorded.',
        'settings_saved' => 'Loyalty settings saved successfully.',
        'confirm_deduct' => 'Are you sure you want to deduct points from this account?',
    ],

    'validation' => [
        'points_positive' => 'Points must be an integer greater than zero.',
        'reason_required' => 'Please provide a reason for this adjustment.',
        'ineligible_account' => 'This account is not eligible for loyalty points.',
        'insufficient_balance' => 'Current balance (:balance) is insufficient for this deduction.',
    ],

    'reasons' => [
        'order_earned' => 'Points earned for order :order',
        'order_canceled' => 'Points reversed for canceled order :order',
        'order_refunded' => 'Points reversed for refund :ref on order :order',
        'order_edited_add' => 'Additional points after editing order :order',
        'order_edited_deduct' => 'Points reduced after editing order :order',
    ],

    'ledger' => [
        'title' => 'Points Movements Ledger',
        'empty' => 'No loyalty point movements recorded yet.',
    ],

    'balances' => [
        'empty' => 'No loyalty accounts match your search.',
    ],

    'reports' => [
        'title' => 'Loyalty Reports',
        'subtitle' => 'Export loyalty balances and movements to Excel without affecting product templates.',
        'summary_note' => 'Circulating balance: :balance pts · Total earned: :earned · Total reversed: :reversed.',
    ],

    'settings' => [
        'title' => 'Loyalty System Settings',
        'enabled_label' => 'Enable loyalty points accrual',
        'enabled_hint' => 'When enabled, only orders created on or after the activation timestamp earn points.',
        'activated_at' => 'First activated at: :date',
        'show_retail_label' => 'Show points to retail customers',
        'show_wholesale_label' => 'Show points to approved merchants',
        'visibility_hint' => 'Visibility is independent of accrual; points continue accruing in the background when enabled.',
        'period_logs_title' => 'System & Visibility Change Log',
    ],

    'export' => [
        'balances_sheet' => 'Balances',
        'ledger_sheet' => 'Movements',
    ],

    'common' => [
        'close' => 'Close',
        'cancel' => 'Cancel',
        'save' => 'Save',
        'search' => 'Search',
        'actions' => 'Actions',
        'yes' => 'Yes',
        'no' => 'No',
    ],
];
