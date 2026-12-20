<?php

namespace App\Services\Inventory;

use App\Models\StockTransfer;
use App\Models\User;

interface StockTransferServiceInterface
{
    /**
     * @param  list<array{ingredient_id: int, quantity: string, unit: string}>  $lines
     */
    public function dispatch(User $actor, int $fromOutletId, int $toOutletId, array $lines, ?string $idempotencyKey = null): StockTransfer;

    public function receive(StockTransfer $transfer, User $actor): StockTransfer;
}
