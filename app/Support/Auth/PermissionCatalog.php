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
        $admin = [...$pos, ...$finance, ...$procurement, 'devices.manage', 'entitlements.manage', 'support.note.private', 'support.assign', 'support.escalate', 'floor.reserve', 'kds.view', 'print.manage'];

        return match ($role) {
            UserRole::Owner, UserRole::Manager => $admin,
            UserRole::Operator => ['pos.access', 'pos.tender', 'pos.split', 'till.open', 'till.close', 'support.note.private'],
            UserRole::Cashier => $pos,
            UserRole::Waiter => ['support.note.private', 'floor.reserve'],
            UserRole::Barista, UserRole::Chef => ['kds.view'],
            UserRole::Customer => [],
        };
    }
}
