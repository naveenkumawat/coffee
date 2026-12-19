<?php

namespace App\Services\Procurement;

use App\Models\GoodsReceipt;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorCreditNote;

interface ProcurementServiceInterface
{
    /**
     * @param  list<array{ingredient_id: int, quantity: string, unit: string}>  $lines
     */
    public function createRequisition(User $actor, array $lines): PurchaseRequisition;

    public function approveRequisition(PurchaseRequisition $requisition, User $actor): PurchaseRequisition;

    /**
     * @param  list<array{ingredient_id: int, quantity: string, unit: string, unit_cost: string}>  $lines
     */
    public function createPurchaseOrder(User $actor, Supplier $supplier, array $lines, ?PurchaseRequisition $requisition = null, ?string $idempotencyKey = null): PurchaseOrder;

    /**
     * @param  list<array{purchase_order_line_id: int, quantity: string, lot_code?: string|null, expires_on?: string|null}>  $lines
     */
    public function receiveGoods(PurchaseOrder $order, User $actor, array $lines, ?string $idempotencyKey = null): GoodsReceipt;

    public function invoiceReceipt(GoodsReceipt $receipt, User $actor, ?string $idempotencyKey = null): PurchaseInvoice;

    public function returnToVendor(GoodsReceipt $receipt, User $actor, int $ingredientId, string $quantity, string $unit, string $reason): VendorCreditNote;
}
