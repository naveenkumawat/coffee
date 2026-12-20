<?php

namespace App\Services\Inventory;

use App\Models\Ingredient;
use App\Models\InventoryLot;
use App\Models\PurchaseInvoice;

class InventoryReportingService implements InventoryReportingServiceInterface
{
    /**
     * @return list<array<string, mixed>>
     */
    public function reorderSuggestions(): array
    {
        return Ingredient::query()
            ->where('is_active', true)
            ->whereColumn('current_stock', '<=', 'reorder_level')
            ->orderBy('name')
            ->get()
            ->map(fn (Ingredient $ingredient): array => [
                'ingredient_id' => $ingredient->id,
                'name' => $ingredient->name,
                'current_stock' => (string) $ingredient->current_stock,
                'reorder_level' => (string) $ingredient->reorder_level,
                'suggested_qty' => bcsub(
                    bcadd((string) $ingredient->reorder_level, (string) ($ingredient->minimum_stock ?: '0'), 3),
                    (string) $ingredient->current_stock,
                    3,
                ),
            ])
            ->all();
    }

    /**
     * @return array{on_hand: string, lot_value: string, payables: string}
     */
    public function valuation(): array
    {
        $onHand = '0.0000';
        Ingredient::query()->each(function (Ingredient $ingredient) use (&$onHand): void {
            $onHand = bcadd($onHand, bcmul((string) $ingredient->current_stock, (string) $ingredient->cost_per_unit, 4), 4);
        });

        $lotValue = '0.0000';
        InventoryLot::query()->where('remaining_base_qty', '>', 0)->each(function (InventoryLot $lot) use (&$lotValue): void {
            $lotValue = bcadd($lotValue, bcmul((string) $lot->remaining_base_qty, (string) $lot->unit_cost, 4), 4);
        });

        $payables = (string) PurchaseInvoice::query()->where('status', 'open')->sum('total');

        return [
            'on_hand' => $onHand,
            'lot_value' => $lotValue,
            'payables' => bcdiv($payables, '1', 2),
        ];
    }
}
