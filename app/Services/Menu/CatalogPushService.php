<?php

namespace App\Services\Menu;

use App\Models\CatalogPush;
use App\Models\CatalogVersion;
use App\Models\ChannelListing;
use App\Models\Outlet;

class CatalogPushService
{
    public function publish(): CatalogVersion
    {
        $snapshot = ChannelListing::query()
            ->where('outlet_id', 1)
            ->get(['product_id', 'channel', 'price', 'is_available', 'updated_at'])
            ->toArray();

        $next = (int) CatalogVersion::query()->max('version') + 1;

        return CatalogVersion::query()->create([
            'version' => $next,
            'snapshot' => $snapshot,
        ]);
    }

    public function pushToOutlet(CatalogVersion $version, Outlet $outlet): CatalogPush
    {
        if ((int) $outlet->getKey() === 1) {
            return CatalogPush::query()->create([
                'catalog_version_id' => $version->getKey(),
                'outlet_id' => $outlet->getKey(),
                'status' => 'skipped_source',
            ]);
        }

        $dirty = ChannelListing::query()
            ->where('outlet_id', $outlet->getKey())
            ->where('updated_at', '>', $version->created_at)
            ->exists();

        if ($dirty) {
            return CatalogPush::query()->create([
                'catalog_version_id' => $version->getKey(),
                'outlet_id' => $outlet->getKey(),
                'status' => 'conflict',
                'conflict_note' => 'Outlet catalog is newer than the published version.',
            ]);
        }

        foreach ($version->snapshot ?? [] as $row) {
            ChannelListing::query()->updateOrCreate(
                [
                    'outlet_id' => $outlet->getKey(),
                    'channel' => $row['channel'],
                    'product_id' => $row['product_id'],
                ],
                [
                    'price' => $row['price'],
                    'is_available' => $row['is_available'],
                ],
            );
        }

        return CatalogPush::query()->create([
            'catalog_version_id' => $version->getKey(),
            'outlet_id' => $outlet->getKey(),
            'status' => 'applied',
        ]);
    }
}
