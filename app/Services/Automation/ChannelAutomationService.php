<?php

namespace App\Services\Automation;

use App\Services\Tenant\ConfigInheritanceService;

class ChannelAutomationService
{
    public function __construct(private ConfigInheritanceService $config) {}

    public function diningAutoAcceptEnabled(): bool
    {
        $value = $this->config->resolve('dining_auto_accept') ?? [];

        return (bool) ($value['enabled'] ?? true);
    }

    public function enableDiningAutoAccept(bool $enabled): void
    {
        $this->config->setTenantDefault('dining_auto_accept', ['enabled' => $enabled]);
    }
}
