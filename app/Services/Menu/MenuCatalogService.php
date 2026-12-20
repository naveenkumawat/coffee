<?php

namespace App\Services\Menu;

use App\Repositories\Menu\MenuCategoryRepositoryInterface;
use App\Repositories\Menu\MenuItemRepositoryInterface;
use App\Services\PublicCache\PublicCacheVersionServiceInterface;
use App\Support\Tenant\TenantCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class MenuCatalogService implements MenuCatalogServiceInterface
{
    public const PUBLIC_MENU_CACHE_KEY = 'menu.public.catalog';

    public const FEATURED_MENU_CACHE_KEY = 'menu.public.featured';

    public function __construct(
        protected MenuCategoryRepositoryInterface $categories,
        protected MenuItemRepositoryInterface $items,
    ) {}

    public function publicCatalog(): Collection
    {
        $key = TenantCache::key(self::PUBLIC_MENU_CACHE_KEY);
        $cached = Cache::get($key);
        if ($cached instanceof Collection) {
            return $cached;
        }

        $fresh = $this->categories->activeWithItems();
        Cache::put($key, $fresh, now()->addMinutes((int) config('coffee.cache.menu_ttl', 15)));

        return $fresh;
    }

    public function featuredItems(): Collection
    {
        return Cache::remember(
            TenantCache::key(self::FEATURED_MENU_CACHE_KEY),
            now()->addMinutes((int) config('coffee.cache.menu_ttl', 15)),
            fn () => $this->items->featured(),
        );
    }

    public function flushPublicCache(): void
    {
        Cache::forget(TenantCache::key(self::PUBLIC_MENU_CACHE_KEY));
        Cache::forget(TenantCache::key(self::FEATURED_MENU_CACHE_KEY));
        app(PublicCacheVersionServiceInterface::class)->bump('menu');
    }
}
