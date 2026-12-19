<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ReplySupportTicketRequest;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketServiceInterface;
use App\Support\Tenant\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SupportTicketController extends Controller
{
    public function __construct(
        private SupportTicketServiceInterface $tickets,
        private TenantContext $context,
    ) {}

    public function index(): View
    {
        $tickets = SupportTicket::query()
            ->withoutGlobalScopes()
            ->where('channel', 'merchant')
            ->latest()
            ->paginate(20);

        return view('platform.support.index', [
            'panel' => 'platform',
            'tickets' => $tickets,
        ]);
    }

    public function show(int $ticket): View
    {
        $ticket = $this->merchantTicket($ticket);

        return view('platform.support.show', [
            'panel' => 'platform',
            'ticket' => $ticket->load('messages.attachments'),
        ]);
    }

    public function reply(ReplySupportTicketRequest $request, int $ticket): RedirectResponse
    {
        $ticket = $this->merchantTicket($ticket);
        $this->context->set((int) $ticket->tenant_id, $ticket->outlet_id ? (int) $ticket->outlet_id : null);

        $this->tickets->reply(
            $ticket,
            (string) $request->validated('body'),
            $request->user('platform'),
            $request->boolean('private_note'),
            $request->file('attachment'),
        );

        return redirect()->route('platform.support.show', $ticket);
    }

    public function escalate(int $ticket): RedirectResponse
    {
        abort_unless(request()->user('platform')?->hasPermission('support.escalate'), 403);
        $ticket = $this->merchantTicket($ticket);
        $this->tickets->escalate($ticket);

        return redirect()->route('platform.support.show', $ticket);
    }

    public function assign(Request $request, int $ticket): RedirectResponse
    {
        abort_unless($request->user('platform')?->hasPermission('support.assign'), 403);
        $ticket = $this->merchantTicket($ticket);
        $validated = $request->validate([
            'assignee_id' => ['required', 'integer'],
        ]);
        $this->tickets->assign($ticket, (int) $validated['assignee_id']);

        return redirect()->route('platform.support.show', $ticket);
    }

    private function merchantTicket(int $id): SupportTicket
    {
        $ticket = SupportTicket::query()->withoutGlobalScopes()->findOrFail($id);
        abort_unless($ticket->channel->value === 'merchant', 404);
        $this->context->set((int) $ticket->tenant_id, $ticket->outlet_id ? (int) $ticket->outlet_id : null);

        return $ticket;
    }
}
