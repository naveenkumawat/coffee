<?php

namespace App\Services\Inventory;

interface InventoryReportingServiceInterface
{
    /**
     * @return list<array<string, mixed>>
     */
    public function reorderSuggestions(): array;

    /**
     * @return array{on_hand: string, lot_value: string, payables: string}
     */
    public function valuation(): array;
}
