<?php

namespace App\Services\Inventory;

use App\Models\ProductionBatch;
use App\Models\User;

interface ProductionServiceInterface
{
    /**
     * @param  array{recipe_id?: int|null, output_ingredient_id: int, output_qty: string, output_unit: string, inputs: list<array{ingredient_id: int, quantity: string, unit: string}>}  $payload
     */
    public function runBatch(User $actor, array $payload, ?string $idempotencyKey = null): ProductionBatch;
}
