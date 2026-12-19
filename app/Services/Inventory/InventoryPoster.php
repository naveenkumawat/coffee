<?php

namespace App\Services\Inventory;

use App\Models\InventoryTransaction;
use App\Transfers\Inventory\InventoryTransactionTransfer;

class InventoryPoster
{
    public function __construct(
        private InventoryServiceInterface $inventory,
    ) {}

    /**
     * @param  array{
     *     ingredient_id: int,
     *     type: string,
     *     quantity: string,
     *     unit: string,
     *     actor_id?: int|null,
     *     reference_type: string,
     *     reference_id: int,
     *     idempotency_key?: string|null,
     *     unit_cost?: string|null,
     *     notes?: string|null
     * }  $payload
     */
    public function post(array $payload): InventoryTransaction
    {
        $transfer = new InventoryTransactionTransfer;
        $transfer->setIngredientId((int) $payload['ingredient_id']);
        $transfer->setTransactionType($payload['type']);
        $transfer->setQuantity((string) $payload['quantity']);
        $transfer->setMeasurementUnit($payload['unit']);
        $transfer->setCreatedBy($payload['actor_id'] ?? null);
        $transfer->setReferenceType($payload['reference_type']);
        $transfer->setReferenceId((int) $payload['reference_id']);
        $transfer->setIdempotencyKey($payload['idempotency_key'] ?? null);
        $transfer->setUnitCost($payload['unit_cost'] ?? null);
        $transfer->setNotes($payload['notes'] ?? null);

        return $this->inventory->recordTransaction($transfer);
    }
}
