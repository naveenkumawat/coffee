<?php

namespace App\Services\Edge;

use App\Models\EdgeCatalogSnapshot;
use App\Models\EdgeNode;
use App\Models\ProductVariant;
use App\Services\WebsiteSetting\WebsiteSettingServiceInterface;
use Illuminate\Support\Facades\DB;

class EdgeCatalogService
{
    public function __construct(private WebsiteSettingServiceInterface $settings) {}

    /**
     * @param  array<int, int>  $availableQty
     */
    public function refresh(EdgeNode $node, array $availableQty = []): EdgeCatalogSnapshot
    {
        $variants = ProductVariant::query()
            ->where('is_active', true)
            ->where('is_available', true)
            ->get(['id', 'product_id', 'name', 'price']);

        $payload = [
            'tax' => $this->settings->taxConfig(),
            'variants' => $variants->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'product_id' => $variant->product_id,
                'name' => $variant->name,
                'price' => (string) $variant->price,
                'available_qty' => $availableQty[$variant->id] ?? 100,
            ])->all(),
        ];

        $latest = EdgeCatalogSnapshot::query()
            ->where('edge_node_id', $node->id)
            ->orderByDesc('version')
            ->first();

        return EdgeCatalogSnapshot::query()->create([
            'outlet_id' => $node->outlet_id,
            'edge_node_id' => $node->id,
            'version' => ($latest?->version ?? 0) + 1,
            'payload' => $payload,
        ]);
    }

    public function current(EdgeNode $node): ?EdgeCatalogSnapshot
    {
        return EdgeCatalogSnapshot::query()
            ->where('edge_node_id', $node->id)
            ->orderByDesc('version')
            ->first();
    }

    public function decrement(EdgeNode $node, int $variantId, int $quantity): bool
    {
        return DB::transaction(function () use ($node, $variantId, $quantity): bool {
            $snapshot = EdgeCatalogSnapshot::query()
                ->where('edge_node_id', $node->id)
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();

            if ($snapshot === null) {
                return false;
            }

            $payload = $snapshot->payload;
            foreach ($payload['variants'] as &$variant) {
                if ((int) $variant['id'] !== $variantId) {
                    continue;
                }
                if ((int) $variant['available_qty'] < $quantity) {
                    return false;
                }
                $variant['available_qty'] = (int) $variant['available_qty'] - $quantity;
                $snapshot->forceFill(['payload' => $payload])->save();

                return true;
            }

            return false;
        });
    }

    public function markCloudTaken(EdgeNode $node, int $variantId): void
    {
        $this->decrement($node, $variantId, 1);
        $snapshot = $this->current($node);
        if ($snapshot === null) {
            return;
        }
        $payload = $snapshot->payload;
        $taken = $payload['cloud_taken'] ?? [];
        $taken[(string) $variantId] = true;
        $payload['cloud_taken'] = $taken;
        $snapshot->forceFill(['payload' => $payload])->save();
    }

    public function cloudTook(EdgeNode $node, int $variantId): bool
    {
        $snapshot = $this->current($node);

        return (bool) ($snapshot?->payload['cloud_taken'][(string) $variantId] ?? false);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function variant(EdgeNode $node, int $variantId): ?array
    {
        $snapshot = $this->current($node);
        foreach ($snapshot?->payload['variants'] ?? [] as $variant) {
            if ((int) $variant['id'] === $variantId) {
                return $variant;
            }
        }

        return null;
    }
}
