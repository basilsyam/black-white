<?php

namespace App\Support;

use App\Models\User;

final class Permissions
{
    public const INCLUDED = 'orders.view';

    public const GROUPS = [
        'orders' => [
            'view',
            'create_manual',
            'edit_customer',
            'edit_lines',
            'change_tracking',
            'confirm',
            'cancel',
            'reverse_status',
            'override_price',
            'edit_discounts',
            'manage_gifts',
            'edit_delivery_fee',
            'edit_after_fulfillment',
            'view_edit_history',
            'manage_tracking_labels',
            'export_shipping',
        ],
        'payments' => ['view', 'record', 'edit', 'void', 'manage_accounts'],
        'refunds' => ['request', 'decide', 'execute'],
        'stock' => ['view', 'adjust', 'review_returns', 'view_movements'],
        'catalog' => [
            'manage_products',
            'publish',
            'archive_restore',
            'manage_brands',
            'manage_categories',
            'manage_media',
            'import_products',
            'export_products',
            'approve_imports',
            'manage_classifications',
            'manage_notes',
            'manage_related',
        ],
        'promotions' => ['manage_discounts', 'manage_merchandise_coupons', 'manage_delivery_coupons'],
        'settings' => ['manage_delivery_fees', 'manage_banners', 'manage_search_suggestions', 'manage_links', 'manage_pending_reminders', 'manage_home_picks', 'manage_price_filters'],
        'merchants' => ['view', 'decide', 'set_activation'],
        'customers' => ['view', 'edit', 'set_activation', 'issue_recovery', 'view_audit'],
        'employees' => ['view', 'create', 'edit', 'set_activation', 'manage_permissions'],
        'reports' => ['view', 'export_excel', 'view_audit'],
        'notifications' => ['read_own', 'manage_settings'],
        'loyalty' => [
            'view_retail',
            'view_wholesale',
            'add_points',
            'deduct_points',
            'view_ledger',
            'view_reports',
            'export_reports',
            'manage_settings',
            'manage_visibility',
        ],
        'backups' => ['view', 'create', 'download', 'restore'],
    ];

    public static function keys(): array
    {
        $keys = [];
        foreach (self::GROUPS as $group => $actions) {
            foreach ($actions as $action) {
                $keys[] = "$group.$action";
            }
        }

        return $keys;
    }

    public static function protected(string $key): bool
    {
        return str_starts_with($key, 'backups.');
    }

    public static function dependency(string $key): ?string
    {
        $group = explode('.', $key)[0];

        return match (true) {
            $key === "$group.view" => null,
            in_array($group, ['employees', 'merchants', 'customers', 'payments', 'stock', 'backups'], true) => "$group.view",
            $key === 'reports.export_excel' => 'reports.view',
            default => null,
        };
    }

    public static function allows(?User $user, string $key): bool
    {
        if (! $user?->active || ! in_array($key, self::keys(), true)) {
            return false;
        }

        if ($user->account_type === 'owner') {
            return true;
        }

        $grants = $user->permissions ?? [];
        $dependency = self::dependency($key);

        return $user->account_type === 'employee'
            && ($key === self::INCLUDED || in_array($key, $grants, true))
            && ($dependency === null || in_array($dependency, $grants, true));
    }
}
