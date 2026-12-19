<?php

namespace App\Http\Controllers\Administrator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ReplySupportTicketRequest;
use App\Http\Requests\Support\StoreSupportTicketRequest;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SupportTicketController extends Controller
{
    public function __construct(private SupportTicketServiceInterface $tickets) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', SupportTicket::class);

        $tickets = SupportTicket::query()->latest()->paginate(20);

        return view('administrator.support.index', [
            'tickets' => $tickets,
            'panel' => 'administrator',
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        $this->authorize('view', $ticket);

        return view('administrator.support.show', [
            'ticket' => $ticket->load('messages.attachments'),
            'panel' => 'administrator',
        ]);
    }

    public function store(StoreSupportTicketRequest $request): RedirectResponse
    {
        $this->authorize('create', SupportTicket::class);

        $ticket = $this->tickets->create($request->validated() + ['source' => 'staff'], $request->user('admin'));

        return redirect()->route('administrator.support.show', $ticket);
    }

    public function reply(ReplySupportTicketRequest $request, SupportTicket $ticket): RedirectResponse
    {
        $private = $request->boolean('private_note');
        $this->authorize($private ? 'addPrivateNote' : 'reply', $ticket);

        $this->tickets->reply(
            $ticket,
            (string) $request->validated('body'),
            $request->user('admin'),
            $private,
            $request->file('attachment'),
        );

        return redirect()->route('administrator.support.show', $ticket);
    }

    public function resolve(SupportTicket $ticket): RedirectResponse
    {
        $this->authorize('resolve', $ticket);
        $this->tickets->resolve($ticket);

        return redirect()->route('administrator.support.show', $ticket);
    }
}
