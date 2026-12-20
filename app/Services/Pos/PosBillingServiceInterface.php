<?php

namespace App\Services\Pos;

use App\Models\Order;
use App\Models\TillSession;
use App\Models\User;

interface PosBillingServiceInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function createTicket(User $actor, array $payload, ?TillSession $till = null): Order;

    public function voidTicket(Order $order, User $actor, ?string $reason = null): Order;
}
