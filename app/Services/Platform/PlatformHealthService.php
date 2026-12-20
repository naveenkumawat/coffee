<?php

namespace App\Services\Platform;

use App\Models\IntegrationJob;
use App\Models\PlatformHealthSnapshot;
use App\Models\SupportTicket;
use App\Models\Tenant;

class PlatformHealthService
{
    public function snapshot(): PlatformHealthSnapshot
    {
        $failed = IntegrationJob::query()->withoutGlobalScopes()->where('status', 'retrying')->count();

        return PlatformHealthSnapshot::query()->create([
            'tenant_count' => Tenant::query()->withoutGlobalScopes()->count(),
            'open_tickets' => SupportTicket::query()->withoutGlobalScopes()->where('status', 'open')->count(),
            'failed_jobs' => $failed,
            'payload' => ['source' => 'simulated'],
        ]);
    }
}
