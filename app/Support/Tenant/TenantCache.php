<?php

namespace App\Support\Tenant;

class TenantCache
{
    public static function key(string $key): string
    {
        $context = app(TenantContext::class);
        $tenantId = $context->id() ?? $context->defaultId();

        if ($tenantId === $context->defaultId()) {
            return $key;
        }

        return 't:'.$tenantId.':'.$key;
    }
}
