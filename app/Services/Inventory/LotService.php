<?php

namespace App\Services\Inventory;

use App\Enums\InventoryTransactionType;
use App\Enums\OperationalNotificationPriority;
use App\Enums\OperationalNotificationType;
use App\Enums\UserRole;
use App\Models\InventoryLot;
use App\Models\User;
use App\Services\OperationalNotification\OperationalNotificationServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LotService
{
    public function __construct(
        private InventoryPoster $poster,
        private OperationalNotificationServiceInterface $notifications,
    ) {}

    public function consumeFefo(int $ingredientId, string $baseQuantity, ?User $actor, string $referenceType, int $referenceId, bool $fefo = true): void
    {
        DB::transaction(function () use ($ingredientId, $baseQuantity, $fefo): void {
            $remaining = bcdiv($baseQuantity, '1', 3);
            $query = InventoryLot::query()
                ->where('ingredient_id', $ingredientId)
                ->where('remaining_base_qty', '>', 0)
                ->where('status', 'available')
                ->lockForUpdate();

            $lots = $fefo
                ? $query->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('id')->get()
                : $query->orderBy('id')->get();

            foreach ($lots as $lot) {
                if (bccomp($remaining, '0', 3) !== 1) {
                    break;
                }

                $take = bccomp((string) $lot->remaining_base_qty, $remaining, 3) === 1
                    ? $remaining
                    : (string) $lot->remaining_base_qty;

                $lot->forceFill([
                    'remaining_base_qty' => bcsub((string) $lot->remaining_base_qty, $take, 3),
                    'status' => bccomp(bcsub((string) $lot->remaining_base_qty, $take, 3), '0', 3) === 1 ? 'available' : 'depleted',
                ])->save();

                $remaining = bcsub($remaining, $take, 3);
            }

            if (bccomp($remaining, '0', 3) === 1 && $lots->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'lot' => 'Insufficient lot quantity for FEFO consumption.',
                ]);
            }
        });
    }

    public function writeOffExpired(User $actor): int
    {
        $count = 0;

        InventoryLot::query()
            ->with('ingredient')
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<', now()->toDateString())
            ->where('remaining_base_qty', '>', 0)
            ->get()
            ->each(function (InventoryLot $lot) use ($actor, &$count): void {
                $qty = (string) $lot->remaining_base_qty;
                $this->poster->post([
                    'ingredient_id' => (int) $lot->ingredient_id,
                    'type' => InventoryTransactionType::Expiry->value,
                    'quantity' => $qty,
                    'unit' => $lot->ingredient?->base_measurement_unit?->value ?? 'g',
                    'actor_id' => $actor->getKey(),
                    'reference_type' => 'inventory_lot',
                    'reference_id' => (int) $lot->getKey(),
                    'idempotency_key' => 'expiry-lot-'.$lot->getKey(),
                    'notes' => 'Expired lot '.$lot->lot_code,
                ]);
                $lot->forceFill(['remaining_base_qty' => '0.000', 'status' => 'expired'])->save();
                $this->notifications->createUniqueAndBroadcast(
                    idempotencyKey: 'inventory.lot.expired.'.$lot->getKey(),
                    type: OperationalNotificationType::InventoryLotExpired->value,
                    category: 'inventory',
                    title: 'Ingredient lot expired',
                    message: 'Lot '.$lot->lot_code.' was written off as expired.',
                    audience: [UserRole::Owner, UserRole::Manager],
                    priority: OperationalNotificationPriority::High,
                    actionRequired: true,
                    subject: $lot,
                    actor: $actor,
                    broadcast: false,
                );
                $count++;
            });

        return $count;
    }
}
