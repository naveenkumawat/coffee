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
        $admin = [...$pos, ...$finance, 'devices.manage', 'entitlements.manage', 'support.note.private', 'support.assign', 'support.escalate'];

        return match ($role) {
            UserRole::Owner, UserRole::Manager => $admin,
            UserRole::Operator => ['pos.access', 'pos.tender', 'pos.split', 'till.open', 'till.close', 'support.note.private'],
            UserRole::Cashier => $pos,
            UserRole::Waiter => ['support.note.private'],
            UserRole::Barista, UserRole::Chef, UserRole::Customer => [],
        };
    }
}
