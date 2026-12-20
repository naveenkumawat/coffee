<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

trait HasPlatformPermissions
{
    public function hasPermission(string $key): bool
    {
        if (in_array($key, ['orders.refund', 'pos.tender', 'pos.void', 'pos.bill'], true)) {
            return false;
        }

        $defaults = $this->isAdmin()
            ? ['support.note.private', 'support.assign', 'support.escalate', 'support.kb.publish', 'entitlements.manage']
            : ['support.note.private', 'support.escalate'];

        if (in_array($key, $defaults, true)) {
            return true;
        }

        return DB::table('platform_user_permissions')
            ->where('platform_user_id', $this->getKey())
            ->where('permission_key', $key)
            ->exists();
    }
}
