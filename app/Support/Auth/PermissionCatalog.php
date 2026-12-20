<?php

namespace App\Support\Auth;

use App\Enums\UserRole;

class PermissionCatalog
{
    /**
     * @return list<string>
     */
    public static function defaultsFor(UserRole $role): array
    {
        $pos = ['pos.access', 'pos.bill', 'pos.tender', 'pos.split', 'till.open', 'till.close'];
        $finance = ['orders.refund', 'orders.refund.approve', 'pos.void', 'reports.financial', 'reports.audit'];
        $procurement = ['procurement.requisition', 'procurement.approve', 'procurement.po', 'procurement.grn', 'procurement.invoice', 'procurement.return', 'inventory.transfer', 'inventory.production', 'inventory.stocktake'];
        $hr = ['hr.manage', 'hr.self', 'payroll.view', 'payroll.approve'];
        $admin = [...$pos, ...$finance, ...$procurement, ...$hr, 'devices.manage', 'entitlements.manage', 'support.note.private', 'support.assign', 'support.escalate', 'floor.reserve', 'kds.view', 'print.manage'];

        return match ($role) {
            UserRole::Owner, UserRole::Manager => $admin,
            UserRole::Operator => ['pos.access', 'pos.tender', 'pos.split', 'till.open', 'till.close', 'support.note.private', 'hr.self'],
            UserRole::Cashier => [...$pos, 'hr.self'],
            UserRole::Waiter => ['support.note.private', 'floor.reserve', 'hr.self'],
            UserRole::Barista, UserRole::Chef => ['kds.view', 'hr.self'],
            UserRole::Customer => [],
        };
    }
}
