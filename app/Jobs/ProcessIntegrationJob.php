<?php

namespace App\Jobs;

use App\Models\IntegrationJob;
use App\Services\Integration\IntegrationRegistry;
use App\Support\Tenant\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessIntegrationJob implements ShouldBeUnique, ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 120;

    public function __construct(public int $integrationJobId) {}

    public function uniqueId(): string
    {
        return 'integration-job-'.$this->integrationJobId;
    }

    public function handle(IntegrationRegistry $registry, TenantContext $context): void
    {
        $job = IntegrationJob::query()->withoutGlobalScopes()->find($this->integrationJobId);
        if ($job === null) {
            return;
        }

        $context->set((int) $job->tenant_id);
        $processed = $registry->process($job);
        if ($processed->status === 'retrying') {
            $this->release(1);
        }
    }
}
