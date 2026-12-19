<?php

namespace App\Support\Tenant;

class TenantStorage
{
    public static function path(string $relative): string
    {
        $relative = ltrim($relative, '/');
        $tenantId = app(TenantContext::class)->requireId();

        return 'tenants/'.$tenantId.'/'.$relative;
    }
}
