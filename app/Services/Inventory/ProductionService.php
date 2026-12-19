<?php

namespace App\Services\Inventory;

use App\Enums\InventoryTransactionType;
use App\Models\Ingredient;
use App\Models\ProductionBatch;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Recipe\RecipeCostingServiceInterface;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;

class ProductionService implements ProductionServiceInterface
{
    public function __construct(
        private InventoryPoster $poster,
        private RecipeCostingServiceInterface $costing,
        private TenantContext $context,
    ) {}

    /**
     * @param  array{recipe_id?: int|null, output_ingredient_id: int, output_qty: string, output_unit: string, inputs: list<array{ingredient_id: int, quantity: string, unit: string}>}  $payload
     */
    public function runBatch(User $actor, array $payload, ?string $idempotencyKey = null): ProductionBatch
    {
        if (filled($idempotencyKey)) {
            $existing = ProductionBatch::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing->load('lines');
            }
        }

        return DB::transaction(function () use ($actor, $payload, $idempotencyKey): ProductionBatch {
            $theoretical = '0.0000';
            $recipeId = $payload['recipe_id'] ?? null;
            if ($recipeId !== null) {
                $recipe = Recipe::query()->find($recipeId);
                if ($recipe !== null) {
                    $theoretical = $this->costing->summarize($recipe)['production_cost'];
                }
            }

            $batch = ProductionBatch::query()->create([
                'outlet_id' => $this->context->outletId() ?? $actor->outlet_id ?? 1,
                'recipe_id' => $recipeId,
                'number' => 'PB-'.now()->format('ymdHis'),
                'status' => 'completed',
                'planned_yield' => $payload['output_qty'],
                'actual_yield' => $payload['output_qty'],
                'yield_unit' => $payload['output_unit'],
                'theoretical_cost' => $theoretical,
                'idempotency_key' => $idempotencyKey,
            ]);

            $actual = '0.0000';

            foreach ($payload['inputs'] as $index => $input) {
                $ingredient = Ingredient::query()->findOrFail($input['ingredient_id']);
                $unitCost = (string) $ingredient->cost_per_unit;
                $lineCost = bcmul($unitCost, (string) $input['quantity'], 4);
                $actual = bcadd($actual, $lineCost, 4);

                $row = $batch->lines()->create([
                    'ingredient_id' => $input['ingredient_id'],
                    'direction' => 'input',
                    'quantity' => $input['quantity'],
                    'unit' => $input['unit'],
                    'unit_cost' => $unitCost,
                ]);

                $this->poster->post([
                    'ingredient_id' => (int) $input['ingredient_id'],
                    'type' => InventoryTransactionType::ProductionInput->value,
                    'quantity' => (string) $input['quantity'],
                    'unit' => $input['unit'],
                    'actor_id' => $actor->getKey(),
                    'reference_type' => 'production_batch_line',
                    'reference_id' => (int) $row->getKey(),
                    'idempotency_key' => ($idempotencyKey ?? ('pb-'.$batch->getKey())).'-in-'.$index,
                    'unit_cost' => $unitCost,
                    'notes' => 'Production '.$batch->number,
                ]);
            }

            $output = $batch->lines()->create([
                'ingredient_id' => $payload['output_ingredient_id'],
                'direction' => 'output',
                'quantity' => $payload['output_qty'],
                'unit' => $payload['output_unit'],
                'unit_cost' => bccomp((string) $payload['output_qty'], '0', 3) === 1
                    ? bcdiv($actual, (string) $payload['output_qty'], 4)
                    : '0.0000',
            ]);

            $this->poster->post([
                'ingredient_id' => (int) $payload['output_ingredient_id'],
                'type' => InventoryTransactionType::ProductionOutput->value,
                'quantity' => (string) $payload['output_qty'],
                'unit' => $payload['output_unit'],
                'actor_id' => $actor->getKey(),
                'reference_type' => 'production_batch_line',
                'reference_id' => (int) $output->getKey(),
                'idempotency_key' => ($idempotencyKey ?? ('pb-'.$batch->getKey())).'-out',
                'unit_cost' => (string) $output->unit_cost,
                'notes' => 'Production yield '.$batch->number,
            ]);

            $batch->forceFill(['actual_cost' => $actual])->save();

            return $batch->fresh('lines');
        });
    }
}
