<?php

namespace App\Services\Feedback;

use App\Enums\SupportChannel;
use App\Enums\SupportSeverity;
use App\Models\Order;
use App\Models\User;
use App\Models\VisitFeedback;
use App\Services\Support\SupportTicketServiceInterface;

class VisitFeedbackService
{
    public function __construct(private SupportTicketServiceInterface $support) {}

    public function submit(User $customer, Order $order, int $nps, ?string $comment = null): VisitFeedback
    {
        $ticketId = null;
        if ($nps <= 6) {
            $ticket = $this->support->create([
                'channel' => SupportChannel::Customer->value,
                'severity' => SupportSeverity::S3->value,
                'subject' => 'NPS follow-up for order '.$order->order_number,
                'body' => $comment ?: 'Customer scored NPS '.$nps,
                'order_id' => $order->getKey(),
            ], $customer);
            $ticketId = $ticket->getKey();
        }

        return VisitFeedback::query()->create([
            'customer_id' => $customer->getKey(),
            'order_id' => $order->getKey(),
            'nps' => $nps,
            'comment' => $comment,
            'support_ticket_id' => $ticketId,
        ]);
    }
}
