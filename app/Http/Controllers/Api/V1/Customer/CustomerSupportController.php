<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\SupportChannel;
use App\Http\Controllers\Api\V1\Concerns\InteractsWithApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ReplySupportTicketRequest;
use App\Http\Requests\Support\StoreSupportTicketRequest;
use App\Http\Resources\Api\V1\SupportTicketResource;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerSupportController extends Controller
{
    use InteractsWithApiResponses;

    public function __construct(private SupportTicketServiceInterface $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SupportTicket::class);

        return $this->respondWithPaginator(
            $this->tickets->paginateForRequester($request->user(), max(1, min(50, (int) $request->integer('per_page', 10)))),
            SupportTicketResource::class,
            'Support tickets retrieved.',
        );
    }

    public function store(StoreSupportTicketRequest $request): JsonResponse
    {
        $this->authorize('create', SupportTicket::class);

        $ticket = $this->tickets->create([
            ...$request->validated(),
            'channel' => SupportChannel::Customer->value,
            'source' => 'pwa',
        ], $request->user());

        return $this->respondWithResource(new SupportTicketResource($ticket), 'Support ticket created.', 201);
    }

    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        $ticket->load('messages');

        $visible = $ticket->messages->filter(
            fn ($message) => $request->user()->can('viewMessage', [$ticket, $message]),
        );
        $ticket->setRelation('messages', $visible->values());

        return $this->respondWithResource(new SupportTicketResource($ticket), 'Support ticket retrieved.');
    }

    public function reply(ReplySupportTicketRequest $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorize('reply', $ticket);

        $this->tickets->reply(
            $ticket,
            (string) $request->validated('body'),
            $request->user(),
            false,
            $request->file('attachment'),
        );

        return $this->respondWithResource(
            new SupportTicketResource($ticket->fresh()->load('messages')),
            'Reply added.',
        );
    }

    public function articles(): JsonResponse
    {
        return $this->respondWithData(
            $this->tickets->publishedArticles('customer')->map(fn ($article) => [
                'slug' => $article->slug,
                'title' => $article->title,
                'body' => $article->body,
            ])->all(),
            'Help articles retrieved.',
        );
    }
}
