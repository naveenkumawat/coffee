<?php

namespace App\Services\PublicCache;

use App\Enums\HomeSectionPlacement;
use App\Events\Realtime\PublicCacheInvalidated;
use App\Services\CafeAvailability\CafeAvailabilityService;
use App\Services\Menu\MenuCatalogService;
use App\Services\Product\ProductCatalogService;
use App\Support\Tenant\TenantCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PublicCacheVersionService implements PublicCacheVersionServiceInterface
{
    public const VERSION_KEY = 'public.cache.version';

    public const INVALIDATED_AT_KEY = 'public.cache.invalidated_at';

    public const REASON_KEY = 'public.cache.reason';

    public const ACTOR_KEY = 'public.cache.actor_id';

    public function snapshot(): array
    {
        $version = $this->currentVersion();

        $invalidatedAt = Cache::get(TenantCache::key(self::INVALIDATED_AT_KEY));
        $reason = Cache::get(TenantCache::key(self::REASON_KEY));

        return [
            'cache_version' => $version,
            'catalog_version' => $version,
            'content_version' => $version,
            'media_version' => $version,
            'invalidated_at' => is_string($invalidatedAt) && $invalidatedAt !== '' ? $invalidatedAt : null,
            'reason' => is_string($reason) && $reason !== '' ? $reason : null,
        ];
    }

    public function currentVersion(): string
    {
        $version = Cache::get(TenantCache::key(self::VERSION_KEY));

        if (is_string($version) && $version !== '') {
            return $version;
        }

        $version = (string) Str::uuid();
        Cache::forever(TenantCache::key(self::VERSION_KEY), $version);

        return $version;
    }

    public function bump(string $reason, ?int $actorId = null): string
    {
        $version = (string) Str::uuid();

        Cache::forever(TenantCache::key(self::VERSION_KEY), $version);
        Cache::forever(TenantCache::key(self::INVALIDATED_AT_KEY), now()->toIso8601String());
        Cache::forever(TenantCache::key(self::REASON_KEY), $reason);
        Cache::forever(TenantCache::key(self::ACTOR_KEY), $actorId);

        PublicCacheInvalidated::dispatch($version);

        return $version;
    }

    public function forgetServerPublicCaches(): void
    {
        Cache::forget(TenantCache::key(ProductCatalogService::PUBLIC_PRODUCT_CACHE_KEY));
        Cache::forget(TenantCache::key(ProductCatalogService::FEATURED_PRODUCT_CACHE_KEY));
        Cache::forget(TenantCache::key(ProductCatalogService::PUBLIC_PRODUCTS_PAYLOAD_CACHE_KEY));
        Cache::forget(TenantCache::key(MenuCatalogService::PUBLIC_MENU_CACHE_KEY));
        Cache::forget(TenantCache::key(MenuCatalogService::FEATURED_MENU_CACHE_KEY));
        Cache::forget(TenantCache::key(CafeAvailabilityService::PUBLIC_CACHE_KEY));
        Cache::forget(TenantCache::key('campaigns.active.popup.v1'));
        Cache::forget(TenantCache::key('campaigns.active.banner.v1'));
        Cache::forget(TenantCache::key('campaigns.active.inline.v1'));
        Cache::forget(TenantCache::key('campaigns.active.landing.v1'));

        foreach (HomeSectionPlacement::cases() as $placement) {
            Cache::forget(TenantCache::key('merchandising.sections.'.$placement->value.'.v1'));
        }
    }

    public function invalidate(string $reason, ?int $actorId = null): string
    {
        $this->forgetServerPublicCaches();
        Cache::forever(TenantCache::key(ProductCatalogService::PUBLIC_CATALOG_VERSION_KEY), (string) Str::uuid());
        Cache::forever(TenantCache::key(ProductCatalogService::PUBLIC_CATALOG_UPDATED_AT_KEY), now()->toIso8601String());

        return $this->bump($reason, $actorId);
    }
}
