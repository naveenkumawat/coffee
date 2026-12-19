<?php

namespace App\Services\Inventory;

use App\Enums\InventoryTransactionType;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\Tenant\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferService implements StockTransferServiceInterface
{
    public function __construct(
        private InventoryPoster $poster,
        private TenantContext $context,
    ) {}

    /**
     * @param  list<array{ingredient_id: int, quantity: string, unit: string}>  $lines
     */
    public function dispatch(User $actor, int $fromOutletId, int $toOutletId, array $lines, ?string $idempotencyKey = null): StockTransfer
    {
        if ($fromOutletId === $toOutletId) {
            throw ValidationException::withMessages(['outlet' => 'Transfer outlets must differ.']);
        }

        if (filled($idempotencyKey)) {
            $existing = StockTransfer::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing->load('lines');
            }
        }

        return DB::transaction(function () use ($actor, $fromOutletId, $toOutletId, $lines, $idempotencyKey): StockTransfer {
            $transfer = StockTransfer::query()->create([
                'from_outlet_id' => $fromOutletId,
                'to_outlet_id' => $toOutletId,
                'number' => 'TR-'.now()->format('ymdHis'),
                'status' => 'in_transit',
                'idempotency_key' => $idempotencyKey,
                'dispatched_at' => now(),
            ]);

            $this->context->set($this->context->id() ?? $this->context->defaultId(), $fromOutletId);

            foreach ($lines as $index => $line) {
                $row = $transfer->lines()->create([
                    'ingredient_id' => $line['ingredient_id'],
                    'quantity' => $line['quantity'],
                    'unit' => $line['unit'],
                    'quantity_received' => '0.000',
                ]);

                $this->poster->post([
                    'ingredient_id' => (int) $line['ingredient_id'],
                    'type' => InventoryTransactionType::TransferDispatch->value,
                    'quantity' => (string) $line['quantity'],
                    'unit' => $line['unit'],
                    'actor_id' => $actor->getKey(),
                    'reference_type' => 'stock_transfer_line',
                    'reference_id' => (int) $row->getKey(),
                    'idempotency_key' => ($idempotencyKey ?? ('tr-'.$transfer->getKey())).'-out-'.$index,
                    'notes' => 'Dispatch '.$transfer->number,
                ]);
            }

            return $transfer->load('lines');
        });
    }

    public function receive(StockTransfer $transfer, User $actor): StockTransfer
    {
        if ($transfer->status === 'received') {
            return $transfer;
        }

        return DB::transaction(function () use ($transfer, $actor): StockTransfer {
            /** @var StockTransfer $locked */
            $locked = StockTransfer::query()->whereKey($transfer->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status === 'received') {
                return $locked;
            }

            $this->context->set($this->context->id() ?? $this->context->defaultId(), (int) $locked->to_outlet_id);

            foreach ($locked->lines as $index => $line) {
                $this->poster->post([
                    'ingredient_id' => (int) $line->ingredient_id,
                    'type' => InventoryTransactionType::TransferReceipt->value,
                    'quantity' => (string) $line->quantity,
                    'unit' => $line->unit,
                    'actor_id' => $actor->getKey(),
                    'reference_type' => 'stock_transfer_line',
                    'reference_id' => (int) $line->getKey(),
                    'idempotency_key' => 'tr-'.$locked->getKey().'-in-'.$index,
                    'notes' => 'Receive '.$locked->number,
                ]);
                $line->forceFill(['quantity_received' => $line->quantity])->save();
            }

            $locked->forceFill([
                'status' => 'received',
                'received_at' => now(),
            ])->save();

            return $locked->fresh('lines');
        });
    }
}
