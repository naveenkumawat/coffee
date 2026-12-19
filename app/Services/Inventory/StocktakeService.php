<?php

namespace App\Services\Inventory;

use App\Enums\InventoryTransactionType;
use App\Models\Ingredient;
use App\Models\Stocktake;
use App\Models\User;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;

class StocktakeService
{
    public function __construct(
        private InventoryPoster $poster,
        private TenantContext $context,
    ) {}

    /**
     * @param  list<array{ingredient_id: int, counted_qty: string, reason?: string|null}>  $lines
     */
    public function post(User $actor, array $lines): Stocktake
    {
        return DB::transaction(function () use ($actor, $lines): Stocktake {
            $stocktake = Stocktake::query()->create([
                'outlet_id' => $this->context->outletId() ?? $actor->outlet_id ?? 1,
                'number' => 'ST-'.now()->format('ymdHis'),
                'status' => 'posted',
                'counted_by' => $actor->getKey(),
                'posted_at' => now(),
            ]);

            foreach ($lines as $index => $line) {
                $ingredient = Ingredient::query()->lockForUpdate()->findOrFail($line['ingredient_id']);
                $system = (string) $ingredient->current_stock;
                $counted = bcdiv((string) $line['counted_qty'], '1', 3);
                $stocktake->lines()->create([
                    'ingredient_id' => $ingredient->id,
                    'system_qty' => $system,
                    'counted_qty' => $counted,
                    'reason' => $line['reason'] ?? 'count',
                ]);

                $delta = bcsub($counted, $system, 3);
                if (bccomp($delta, '0', 3) === 0) {
                    continue;
                }

                $type = bccomp($delta, '0', 3) === 1
                    ? InventoryTransactionType::ManualAddition
                    : InventoryTransactionType::Correction;

                $this->poster->post([
                    'ingredient_id' => (int) $ingredient->id,
                    'type' => $type->value,
                    'quantity' => $type === InventoryTransactionType::Correction ? $counted : ltrim($delta, '+'),
                    'unit' => $ingredient->base_measurement_unit?->value ?? 'g',
                    'actor_id' => $actor->getKey(),
                    'reference_type' => 'stocktake',
                    'reference_id' => (int) $stocktake->getKey(),
                    'idempotency_key' => 'st-'.$stocktake->getKey().'-'.$index,
                    'notes' => $line['reason'] ?? 'stocktake',
                ]);
            }

            return $stocktake->load('lines');
        });
    }
}
