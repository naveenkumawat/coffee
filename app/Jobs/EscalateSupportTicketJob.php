<?php

namespace App\Jobs;

use App\Models\SupportTicket;
use App\Services\Support\SupportTicketServiceInterface;
use App\Support\Tenant\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class EscalateSupportTicketJob implements ShouldBeUnique, ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $uniqueFor = 120;

    public function __construct(public int $supportTicketId) {}

    public function uniqueId(): string
    {
        return 'support-ticket-escalate-'.$this->supportTicketId;
    }

    public function handle(SupportTicketServiceInterface $service, TenantContext $context): void
    {
        $ticket = SupportTicket::query()->withoutGlobalScopes()->find($this->supportTicketId);

        if ($ticket === null) {
            return;
        }

        $context->set((int) $ticket->tenant_id, $ticket->outlet_id ? (int) $ticket->outlet_id : null);
        $service->escalateIfDue($ticket);
    }
}
