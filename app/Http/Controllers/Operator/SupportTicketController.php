<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ReplySupportTicketRequest;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class SupportTicketController extends Controller
{
    public function __construct(private SupportTicketServiceInterface $tickets) {}

    public function index(): View
    {
        $this->authorize('viewAny', SupportTicket::class);

        return view('operator.support.index', [
            'tickets' => SupportTicket::query()->latest()->paginate(20),
            'panel' => 'operator',
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        $this->authorize('view', $ticket);

        return view('operator.support.show', [
            'ticket' => $ticket->load('messages.attachments'),
            'panel' => 'operator',
        ]);
    }

    public function reply(ReplySupportTicketRequest $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorize('reply', $ticket);
        $this->tickets->reply($ticket, (string) $request->validated('body'), $request->user('admin'), false, $request->file('attachment'));

        return redirect()->route('operator.support.show', $ticket);
    }
}
