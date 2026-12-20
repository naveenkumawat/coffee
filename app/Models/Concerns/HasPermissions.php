<?php

namespace App\Models\Concerns;

use App\Enums\UserRole;
use App\Models\CustomRole;
use App\Models\RolePermission;
use App\Support\Auth\PermissionCatalog;
use App\Support\Tenant\TenantContext;

trait HasPermissions
{
    public function hasPermission(string $key): bool
    {
        $role = $this->role instanceof UserRole ? $this->role : UserRole::tryFrom((string) $this->role);

        if ($role === null) {
            return false;
        }

        $granted = PermissionCatalog::defaultsFor($role);

        if ($this->custom_role_id) {
            $custom = CustomRole::query()->with('permissions')->find($this->custom_role_id);
            if ($custom !== null) {
                $granted = array_values(array_unique([
                    ...$granted,
                    ...$custom->permissions->pluck('key')->all(),
                ]));
            }
        }

        $tenantId = app(TenantContext::class)->id() ?? $this->tenant_id;
        $overrides = RolePermission::query()
            ->where('role', $role->value)
            ->where(function ($query) use ($tenantId): void {
                $query->whereNull('tenant_id');
                if ($tenantId !== null) {
                    $query->orWhere('tenant_id', $tenantId);
                }
            })
            ->with('permission')
            ->get()
            ->pluck('permission.key')
            ->filter()
            ->all();

        if ($overrides !== []) {
            $granted = array_values(array_unique([...$granted, ...$overrides]));
        }

        return in_array($key, $granted, true);
    }
}
