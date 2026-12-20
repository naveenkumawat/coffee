<?php

namespace App\Support\Tenant;

class TenantContext
{
    private ?int $tenantId = null;

    private ?int $outletId = null;

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function outletId(): ?int
    {
        return $this->outletId;
    }

    public function requireId(): int
    {
        return $this->tenantId ?? $this->defaultId();
    }

    public function defaultId(): int
    {
        return (int) config('coffee.tenancy.default_id', 1);
    }

    public function isDefault(): bool
    {
        return $this->requireId() === $this->defaultId();
    }

    public function set(?int $tenantId, ?int $outletId = null): void
    {
        $this->tenantId = $tenantId;
        $this->outletId = $outletId;
    }

    public function useDefault(): void
    {
        $this->set($this->defaultId(), 1);
    }

    public function flush(): void
    {
        $this->tenantId = null;
        $this->outletId = null;
    }
}
