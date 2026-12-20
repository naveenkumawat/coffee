<?php

namespace Tests\Feature;

use App\Enums\ProductServingUnit;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Menu\MenuCatalogService;
use App\Services\Tenant\TenantServiceInterface;
use App\Services\Till\TillSessionServiceInterface;
use App\Support\Tenant\TenantCache;
use App\Support\Tenant\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RcReleaseRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_second_tenant_owner_can_sign_in_while_context_is_default_tenant(): void
    {
        $away = app(TenantServiceInterface::class)->onboard([
            'name' => 'Garden Login',
            'slug' => 'garden-login',
            'owner_name' => 'Garden',
            'owner_email' => 'garden.login@example.test',
            'owner_password' => 'secret123',
        ]);
        app(TenantContext::class)->useDefault();

        $this->assertNull(User::query()->where('email', 'garden.login@example.test')->first());

        $this->post(route('administrator.login.store'), [
            'email' => 'garden.login@example.test',
            'password' => 'secret123',
        ])->assertRedirect(route('administrator.dashboard'));

        $this->assertAuthenticatedAs($away['owner'], 'admin');
    }

    public function test_pos_ticket_store_ignores_sibling_zero_quantity_and_rejects_all_zero(): void
    {
        $cashier = User::factory()->cashier()->create(['outlet_id' => 1]);
        $category = ProductCategory::factory()->create();
        $first = ProductVariant::factory()->create([
            'product_id' => Product::factory()->create([
                'product_category_id' => $category->id,
                'is_active' => true,
                'is_available' => true,
            ])->id,
            'serving_size_unit' => ProductServingUnit::Milliliter,
            'price' => '10.00',
            'is_active' => true,
            'is_available' => true,
        ]);
        $second = ProductVariant::factory()->create([
            'product_id' => Product::factory()->create([
                'product_category_id' => $category->id,
                'is_active' => true,
                'is_available' => true,
            ])->id,
            'serving_size_unit' => ProductServingUnit::Milliliter,
            'price' => '12.00',
            'is_active' => true,
            'is_available' => true,
        ]);
        app(TillSessionServiceInterface::class)->open($cashier, '20.00');

        $this->actingAs($cashier, 'admin')
            ->post(route('cashier.tickets.store'), [
                'mode' => 'walk_in',
                'items' => [
                    ['product_variant_id' => $first->id, 'quantity' => 1],
                    ['product_variant_id' => $second->id, 'quantity' => 0],
                ],
            ])
            ->assertRedirect();

        $order = Order::query()->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame(1, $order->items()->count());

        $this->actingAs($cashier, 'admin')
            ->from(route('cashier.tickets.create'))
            ->post(route('cashier.tickets.store'), [
                'mode' => 'walk_in',
                'items' => [
                    ['product_variant_id' => $first->id, 'quantity' => 0],
                    ['product_variant_id' => $second->id, 'quantity' => 0],
                ],
            ])
            ->assertRedirect(route('cashier.tickets.create'))
            ->assertSessionHasErrors('items');
    }

    public function test_menu_board_catalog_rebuilds_when_cache_is_not_a_collection(): void
    {
        Cache::put(TenantCache::key(MenuCatalogService::PUBLIC_MENU_CACHE_KEY), new \stdClass);
        $catalog = app(MenuCatalogService::class)->publicCatalog();
        $this->assertInstanceOf(Collection::class, $catalog);

        app(MenuCatalogService::class)->flushPublicCache();
        $this->assertNull(Cache::get(TenantCache::key(MenuCatalogService::PUBLIC_MENU_CACHE_KEY)));
        $this->get(route('display.menu'))->assertOk();
    }
}
