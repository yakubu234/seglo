<?php

namespace App\Support;

final class DisabledPosPermissions
{
    private const GROUPS = [
        'customer', 'customer_receive', 'fixed_asset_item', 'fixed_asset_stock_in',
        'fixed_asset_stock_out', 'quotation', 'marketing', 'salary', 'employee_advance_payment',
    ];

    private const NAMES = [
        'ecommerce-cms', 'security-update', 'report-customer_receive_report',
        'report-customer_ledger_report', 'report-customer_balance_report', 'report-salary_report',
        'report-available_loyalty_point_report', 'report-usage_loyalty_point_report',
    ];

    public static function enabledQuery($query): void
    {
        $query->whereNotIn('permissions.group_name', self::GROUPS)
            ->whereNotIn('permissions.name', self::NAMES);
    }

    public static function includes(object $permission): bool
    {
        return in_array($permission->group_name, self::GROUPS, true)
            || in_array($permission->name, self::NAMES, true);
    }
}
