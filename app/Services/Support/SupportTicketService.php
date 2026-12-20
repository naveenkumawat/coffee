<?php

namespace App\Services\Support;

use App\Enums\SupportChannel;
use App\Enums\SupportMessageVisibility;
use App\Enums\SupportSeverity;
use App\Enums\SupportTicketStatus;
use App\Jobs\EscalateSupportTicketJob;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PlatformUser;
use App\Models\SupportAttachment;
use App\Models\SupportKbArticle;
use App\Models\SupportKbArticleRevision;
use App\Models\SupportMessage;
use App\Models\SupportSlaPolicy;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Tenant\TenantContext;
use App\Support\Tenant\TenantStorage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupportTicketService implements SupportTicketServiceInterface
{
    public function __construct(private TenantContext $context) {}

    public function create(array $payload, User|PlatformUser $requester): SupportTicket
    {
        $channel = SupportChannel::from((string) $payload['channel']);
        $severity = SupportSeverity::from((string) ($payload['severity'] ?? SupportSeverity::S3->value));
        $tenantId = (int) ($payload['tenant_id'] ?? $this->context->requireId());

        $orderId = isset($payload['order_id']) ? (int) $payload['order_id'] : null;
        if ($orderId !== null) {
            $order = Order::query()->withoutGlobalScopes()->whereKey($orderId)->first();
            if ($order === null || (int) $order->tenant_id !== $tenantId) {
                throw ValidationException::withMessages(['order_id' => 'The selected order is invalid.']);
            }
            if ($requester instanceof User && $requester->hasRole('customer') && (int) $order->customer_id !== (int) $requester->getKey()) {
                throw ValidationException::withMessages(['order_id' => 'The selected order is invalid.']);
            }
        }

        $paymentAttemptId = isset($payload['payment_attempt_id']) ? (int) $payload['payment_attempt_id'] : null;
        if ($paymentAttemptId !== null) {
            $attempt = PaymentAttempt::query()->withoutGlobalScopes()->whereKey($paymentAttemptId)->first();
            if ($attempt === null || (int) $attempt->tenant_id !== $tenantId) {
                throw ValidationException::withMessages(['payment_attempt_id' => 'The selected payment is invalid.']);
            }
        }

        $policy = SupportSlaPolicy::query()
            ->where('channel', $channel->value)
            ->where('severity', $severity->value)
            ->orderByRaw('tenant_id is null')
            ->where(function ($query) use ($tenantId): void {
                $query->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
            })
            ->first();

        $now = CarbonImmutable::now($this->timezone());
        $firstDue = $policy
            ? $now->addMinutes((int) $policy->first_response_minutes)
            : $now->addHours(4);
        $resolutionDue = $policy
            ? $now->addMinutes((int) $policy->resolution_minutes)
            : $now->addDays(2);

        $ticket = DB::transaction(function () use ($payload, $requester, $channel, $severity, $tenantId, $orderId, $paymentAttemptId, $policy, $firstDue, $resolutionDue): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'uuid' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'outlet_id' => $payload['outlet_id'] ?? $this->context->outletId(),
                'channel' => $channel,
                'status' => SupportTicketStatus::Open,
                'severity' => $severity,
                'category' => $payload['category'] ?? null,
                'subject' => $payload['subject'],
                'requester_type' => $requester instanceof PlatformUser ? 'platform' : ($requester instanceof User && ! $requester->hasRole('customer') ? 'staff' : 'customer'),
                'requester_id' => (int) $requester->getKey(),
                'sla_policy_id' => $policy?->getKey(),
                'first_response_due_at' => $firstDue,
                'resolution_due_at' => $resolutionDue,
                'order_id' => $orderId,
                'payment_attempt_id' => $paymentAttemptId,
                'dining_session_id' => $payload['dining_session_id'] ?? null,
                'source' => $payload['source'] ?? 'pwa',
            ]);

            SupportMessage::query()->create([
                'ticket_id' => $ticket->getKey(),
                'author_type' => $ticket->requester_type,
                'author_id' => (int) $requester->getKey(),
                'visibility' => SupportMessageVisibility::Public,
                'body' => $payload['body'],
            ]);

            return $ticket;
        });

        EscalateSupportTicketJob::dispatch((int) $ticket->getKey())
            ->delay($firstDue);

        return $ticket->load('messages');
    }

    public function reply(SupportTicket $ticket, string $body, User|PlatformUser $author, bool $privateNote = false, ?UploadedFile $attachment = null): SupportMessage
    {
        if ($ticket->status === SupportTicketStatus::Closed) {
            throw ValidationException::withMessages(['ticket' => 'Closed tickets cannot be updated.']);
        }

        if ($privateNote && $author instanceof User && $author->hasRole('customer')) {
            throw ValidationException::withMessages(['visibility' => 'Customers cannot add private notes.']);
        }

        $message = SupportMessage::query()->create([
            'ticket_id' => $ticket->getKey(),
            'author_type' => $author instanceof PlatformUser ? 'platform' : ($author instanceof User && ! $author->hasRole('customer') ? 'staff' : 'customer'),
            'author_id' => (int) $author->getKey(),
            'visibility' => $privateNote ? SupportMessageVisibility::PrivateNote : SupportMessageVisibility::Public,
            'body' => $body,
        ]);

        if ($attachment !== null) {
            $path = $attachment->store(TenantStorage::path('support/'.$ticket->getKey()), 'local');
            SupportAttachment::query()->create([
                'message_id' => $message->getKey(),
                'disk' => 'local',
                'path' => $path,
                'original_name' => $attachment->getClientOriginalName(),
                'mime' => $attachment->getClientMimeType(),
                'size' => $attachment->getSize() ?: 0,
            ]);
        }

        if ($ticket->first_responded_at === null && ! $privateNote && ! ($author instanceof User && $author->hasRole('customer') && (int) $author->getKey() === (int) $ticket->requester_id)) {
            $ticket->forceFill(['first_responded_at' => now()])->save();
        }

        if (! $privateNote && $author instanceof User && $author->hasRole('customer')) {
            $ticket->forceFill(['status' => SupportTicketStatus::Open])->save();
        }

        return $message->load('attachments');
    }

    public function assign(SupportTicket $ticket, int $assigneeId): SupportTicket
    {
        $ticket->forceFill(['assignee_id' => $assigneeId])->save();

        return $ticket->fresh();
    }

    public function resolve(SupportTicket $ticket): SupportTicket
    {
        $ticket->forceFill([
            'status' => SupportTicketStatus::Resolved,
            'resolved_at' => now(),
        ])->save();

        return $ticket->fresh();
    }

    public function close(SupportTicket $ticket): SupportTicket
    {
        $ticket->forceFill([
            'status' => SupportTicketStatus::Closed,
            'closed_at' => now(),
        ])->save();

        return $ticket->fresh();
    }

    public function escalateIfDue(SupportTicket $ticket): void
    {
        if ($ticket->first_responded_at !== null) {
            return;
        }

        if (! in_array($ticket->status, [SupportTicketStatus::Open, SupportTicketStatus::Escalated], true)) {
            return;
        }

        if ($ticket->first_response_due_at === null || $ticket->first_response_due_at->isFuture()) {
            return;
        }

        $ticket->forceFill(['status' => SupportTicketStatus::Escalated])->save();
    }

    public function escalate(SupportTicket $ticket): SupportTicket
    {
        $ticket->forceFill(['status' => SupportTicketStatus::Escalated])->save();

        return $ticket->fresh();
    }

    public function publishArticle(array $payload): SupportKbArticle
    {
        $article = SupportKbArticle::query()->updateOrCreate(
            ['slug' => $payload['slug']],
            [
                'tenant_id' => $payload['tenant_id'] ?? null,
                'audience' => $payload['audience'] ?? 'customer',
                'title' => $payload['title'],
                'body' => $payload['body'],
                'is_published' => true,
            ],
        );

        SupportKbArticleRevision::query()->create([
            'support_kb_article_id' => $article->getKey(),
            'title' => $article->title,
            'body' => $article->body,
            'edited_by_platform_user_id' => $payload['editor_id'] ?? null,
        ]);

        return $article;
    }

    public function paginateForRequester(User $user, int $perPage = 10): LengthAwarePaginator
    {
        return SupportTicket::query()
            ->where('requester_type', 'customer')
            ->where('requester_id', $user->getKey())
            ->latest()
            ->paginate($perPage);
    }

    public function publishedArticles(?string $audience = null): Collection
    {
        return SupportKbArticle::query()
            ->where('is_published', true)
            ->where(function ($query): void {
                $query->whereNull('tenant_id')
                    ->orWhere('tenant_id', $this->context->requireId());
            })
            ->when($audience, fn ($query, $value) => $query->where('audience', $value))
            ->orderBy('title')
            ->get();
    }

    private function timezone(): string
    {
        return (string) config('app.timezone', 'Asia/Kolkata');
    }
}
