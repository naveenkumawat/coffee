<?php

namespace App\Services\Procurement;

use App\Enums\InventoryTransactionType;
use App\Enums\OperationalNotificationPriority;
use App\Enums\OperationalNotificationType;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\GoodsReceipt;
use App\Models\Ingredient;
use App\Models\InventoryLot;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseRequisition;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorCreditNote;
use App\Services\Inventory\InventoryPoster;
use App\Services\OperationalNotification\OperationalNotificationServiceInterface;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcurementService implements ProcurementServiceInterface
{
    public function __construct(
        private InventoryPoster $poster,
        private TenantContext $context,
        private OperationalNotificationServiceInterface $notifications,
    ) {}

    /**
     * @param  list<array{ingredient_id: int, quantity: string, unit: string}>  $lines
     */
    public function createRequisition(User $actor, array $lines): PurchaseRequisition
    {
        $this->assertPermission($actor, 'procurement.requisition');

        return DB::transaction(function () use ($actor, $lines): PurchaseRequisition {
            $req = PurchaseRequisition::query()->create([
                'outlet_id' => $this->context->outletId() ?? $actor->outlet_id ?? 1,
                'number' => 'PR-'.now()->format('ymdHis'),
                'status' => 'submitted',
                'requested_by' => $actor->getKey(),
            ]);

            foreach ($lines as $line) {
                $req->lines()->create([
                    'ingredient_id' => $line['ingredient_id'],
                    'quantity' => $line['quantity'],
                    'unit' => $line['unit'],
                ]);
            }

            return $req->load('lines');
        });
    }

    public function approveRequisition(PurchaseRequisition $requisition, User $actor): PurchaseRequisition
    {
        $this->assertPermission($actor, 'procurement.approve');

        $requisition->forceFill([
            'status' => 'approved',
            'approved_by' => $actor->getKey(),
            'approved_at' => now(),
        ])->save();

        AuditEvent::query()->create([
            'actor_type' => User::class,
            'actor_id' => $actor->getKey(),
            'action' => 'procurement.requisition.approved',
            'subject_type' => PurchaseRequisition::class,
            'subject_id' => $requisition->getKey(),
        ]);

        $this->notifications->createUniqueAndBroadcast(
            idempotencyKey: 'procurement.pr.approved.'.$requisition->getKey(),
            type: OperationalNotificationType::ProcurementRequisitionApproved->value,
            category: 'procurement',
            title: 'Purchase requisition approved',
            message: 'Requisition '.$requisition->number.' is approved and may be converted to a purchase order.',
            audience: [UserRole::Owner, UserRole::Manager],
            priority: OperationalNotificationPriority::Normal,
            actionRequired: false,
            subject: $requisition,
            actor: $actor,
            broadcast: false,
        );

        return $requisition->fresh('lines');
    }

    /**
     * @param  list<array{ingredient_id: int, quantity: string, unit: string, unit_cost: string}>  $lines
     */
    public function createPurchaseOrder(User $actor, Supplier $supplier, array $lines, ?PurchaseRequisition $requisition = null, ?string $idempotencyKey = null): PurchaseOrder
    {
        $this->assertPermission($actor, 'procurement.po');

        if (filled($idempotencyKey)) {
            $existing = PurchaseOrder::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing->load('lines');
            }
        }

        return DB::transaction(function () use ($actor, $supplier, $lines, $requisition, $idempotencyKey): PurchaseOrder {
            $po = PurchaseOrder::query()->create([
                'outlet_id' => $this->context->outletId() ?? $actor->outlet_id ?? 1,
                'supplier_id' => $supplier->getKey(),
                'purchase_requisition_id' => $requisition?->getKey(),
                'number' => 'PO-'.now()->format('ymdHis'),
                'status' => 'open',
                'idempotency_key' => $idempotencyKey,
            ]);

            foreach ($lines as $line) {
                $po->lines()->create([
                    'ingredient_id' => $line['ingredient_id'],
                    'quantity_ordered' => $line['quantity'],
                    'quantity_received' => '0.000',
                    'unit' => $line['unit'],
                    'unit_cost' => $line['unit_cost'],
                ]);
            }

            if ($requisition !== null) {
                $requisition->forceFill(['status' => 'converted'])->save();
            }

            return $po->load('lines');
        });
    }

    /**
     * @param  list<array{purchase_order_line_id: int, quantity: string, lot_code?: string|null, expires_on?: string|null}>  $lines
     */
    public function receiveGoods(PurchaseOrder $order, User $actor, array $lines, ?string $idempotencyKey = null): GoodsReceipt
    {
        $this->assertPermission($actor, 'procurement.grn');

        if (filled($idempotencyKey)) {
            $existing = GoodsReceipt::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing->load('lines');
            }
        }

        return DB::transaction(function () use ($order, $actor, $lines, $idempotencyKey): GoodsReceipt {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $receipt = GoodsReceipt::query()->create([
                'purchase_order_id' => $locked->getKey(),
                'number' => 'GRN-'.now()->format('ymdHis'),
                'idempotency_key' => $idempotencyKey,
                'received_by' => $actor->getKey(),
                'received_at' => now(),
            ]);

            $outletId = (int) ($locked->outlet_id ?? $this->context->outletId() ?? 1);

            foreach ($lines as $index => $line) {
                /** @var PurchaseOrderLine $poLine */
                $poLine = PurchaseOrderLine::query()->whereKey($line['purchase_order_line_id'])->lockForUpdate()->firstOrFail();
                $qty = bcdiv((string) $line['quantity'], '1', 3);
                $remaining = bcsub((string) $poLine->quantity_ordered, (string) $poLine->quantity_received, 3);

                if (bccomp($qty, $remaining, 3) === 1) {
                    throw ValidationException::withMessages([
                        "lines.$index.quantity" => 'Receipt exceeds the open purchase order quantity.',
                    ]);
                }

                $grnLine = $receipt->lines()->create([
                    'purchase_order_line_id' => $poLine->getKey(),
                    'ingredient_id' => $poLine->ingredient_id,
                    'quantity' => $qty,
                    'unit' => $poLine->unit,
                    'lot_code' => $line['lot_code'] ?? ('LOT-'.$receipt->getKey().'-'.$index),
                    'expires_on' => $line['expires_on'] ?? null,
                    'unit_cost' => $poLine->unit_cost,
                ]);

                $poLine->forceFill([
                    'quantity_received' => bcadd((string) $poLine->quantity_received, $qty, 3),
                ])->save();

                $this->poster->post([
                    'ingredient_id' => (int) $poLine->ingredient_id,
                    'type' => InventoryTransactionType::Purchase->value,
                    'quantity' => $qty,
                    'unit' => $poLine->unit,
                    'actor_id' => $actor->getKey(),
                    'reference_type' => 'goods_receipt_line',
                    'reference_id' => (int) $grnLine->getKey(),
                    'idempotency_key' => ($idempotencyKey ?? ('grn-'.$receipt->getKey())).'-line-'.$index,
                    'unit_cost' => (string) $poLine->unit_cost,
                    'notes' => 'GRN '.$receipt->number,
                ]);

                InventoryLot::query()->create([
                    'outlet_id' => $outletId,
                    'ingredient_id' => $poLine->ingredient_id,
                    'lot_code' => $line['lot_code'] ?? ('LOT-'.$receipt->getKey().'-'.$index),
                    'expires_on' => $line['expires_on'] ?? null,
                    'received_base_qty' => $qty,
                    'remaining_base_qty' => $qty,
                    'unit_cost' => $poLine->unit_cost,
                    'status' => 'available',
                ]);

                $ingredient = Ingredient::query()->whereKey($poLine->ingredient_id)->first();
                if ($ingredient !== null) {
                    $ingredient->forceFill(['cost_per_unit' => $poLine->unit_cost])->save();
                }
            }

            $open = $locked->lines()->get()->contains(
                fn (PurchaseOrderLine $line): bool => bccomp((string) $line->quantity_received, (string) $line->quantity_ordered, 3) === -1,
            );
            $locked->forceFill(['status' => $open ? 'partial' : 'received'])->save();

            return $receipt->load('lines');
        });
    }

    public function invoiceReceipt(GoodsReceipt $receipt, User $actor, ?string $idempotencyKey = null): PurchaseInvoice
    {
        $this->assertPermission($actor, 'procurement.invoice');

        if (filled($idempotencyKey)) {
            $existing = PurchaseInvoice::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $receipt->loadMissing('lines', 'purchaseOrder');
        $subtotal = '0.00';
        foreach ($receipt->lines as $line) {
            $subtotal = bcadd($subtotal, bcmul((string) $line->quantity, (string) $line->unit_cost, 4), 2);
        }

        return PurchaseInvoice::query()->create([
            'supplier_id' => $receipt->purchaseOrder?->supplier_id,
            'purchase_order_id' => $receipt->purchase_order_id,
            'goods_receipt_id' => $receipt->getKey(),
            'number' => 'PINV-'.now()->format('ymdHis'),
            'subtotal' => $subtotal,
            'tax_amount' => '0.00',
            'total' => $subtotal,
            'paid_amount' => '0.00',
            'status' => 'open',
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    public function returnToVendor(GoodsReceipt $receipt, User $actor, int $ingredientId, string $quantity, string $unit, string $reason): VendorCreditNote
    {
        $this->assertPermission($actor, 'procurement.return');

        $this->poster->post([
            'ingredient_id' => $ingredientId,
            'type' => InventoryTransactionType::PurchaseReturn->value,
            'quantity' => $quantity,
            'unit' => $unit,
            'actor_id' => $actor->getKey(),
            'reference_type' => 'goods_receipt',
            'reference_id' => (int) $receipt->getKey(),
            'idempotency_key' => 'return-'.$receipt->getKey().'-'.$ingredientId.'-'.$quantity,
            'notes' => $reason,
        ]);

        $lot = InventoryLot::query()
            ->where('ingredient_id', $ingredientId)
            ->where('remaining_base_qty', '>', 0)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        if ($lot !== null) {
            $lot->forceFill([
                'remaining_base_qty' => bcsub((string) $lot->remaining_base_qty, $quantity, 3),
            ])->save();
        }

        $amount = bcmul($quantity, (string) ($lot?->unit_cost ?? '0'), 2);

        return VendorCreditNote::query()->create([
            'supplier_id' => $receipt->purchaseOrder?->supplier_id,
            'purchase_invoice_id' => PurchaseInvoice::query()->where('goods_receipt_id', $receipt->getKey())->value('id'),
            'number' => 'CN-'.now()->format('ymdHis'),
            'amount' => $amount,
            'reason' => $reason,
        ]);
    }

    private function assertPermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission) && ! $actor->canManageIngredients()) {
            throw ValidationException::withMessages([
                'procurement' => 'You are not allowed to perform this procurement action.',
            ]);
        }
    }
}
