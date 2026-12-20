<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\SupportMessageVisibility;
use App\Models\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupportTicket
 */
class SupportTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $includePrivate = $user !== null && method_exists($user, 'hasRole') && ! $user->hasRole('customer');

        $messages = $this->relationLoaded('messages')
            ? $this->messages
                ->filter(fn ($message) => $includePrivate || $message->visibility === SupportMessageVisibility::Public)
                ->values()
            : collect();

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'channel' => $this->channel?->value ?? $this->channel,
            'status' => $this->status?->value ?? $this->status,
            'severity' => $this->severity?->value ?? $this->severity,
            'subject' => $this->subject,
            'category' => $this->category,
            'order_id' => $this->order_id,
            'payment_attempt_id' => $this->payment_attempt_id,
            'first_response_due_at' => optional($this->first_response_due_at)?->toIso8601String(),
            'resolution_due_at' => optional($this->resolution_due_at)?->toIso8601String(),
            'messages' => $messages->map(fn ($message) => [
                'id' => $message->id,
                'visibility' => $message->visibility?->value ?? $message->visibility,
                'body' => $message->body,
                'author_type' => $message->author_type,
                'created_at' => optional($message->created_at)?->toIso8601String(),
            ])->all(),
        ];
    }
}
