<?php

namespace Tests\Feature;

use App\Enums\ProductServingUnit;
use App\Models\EdgeEvent;
use App\Models\EdgeOutbox;
use App\Models\EdgeStockAllocation;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\RegisteredDevice;
use App\Models\User;
use App\Services\Edge\EdgeCatalogService;
use App\Services\Edge\EdgeNodeService;
use App\Services\Edge\EdgePosService;
use App\Services\Edge\EdgeSyncService;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Wave8OfflinePosTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_cash_window_devices_replay_and_five_day_cap(): void
    {
        Carbon::setTestNow('2026-01-01 08:00:00');
        $cashier = User::factory()->cashier()->create(['outlet_id' => 1]);
        $variant = $this->makePurchasableVariant('12.00');
        $nodes = app(EdgeNodeService::class);
        $pos = app(EdgePosService::class);
        $node = $nodes->provision(1);
        app(EdgeCatalogService::class)->refresh($node, [$variant->id => 20]);
        $posDevice = $nodes->attachDevice($node, 'POS-1', 'pos', 'token-pos', ['pos.bill', 'pos.tender', 'pos.access']);
        $kdsDevice = $nodes->attachDevice($node, 'KDS-1', 'kds', 'token-kds', ['pos.access']);
        $nodes->disconnect($node);
        $node = $node->fresh();

        $firstId = '11111111-1111-1111-1111-111111111111';
        $sale = $pos->recordCashSale($node, $posDevice, $cashier, [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ], 'cash', $firstId);
        $again = $pos->recordCashSale($node, $posDevice, $cashier, [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ], 'cash', $firstId);
        $this->assertTrue($sale->is($again));

        Carbon::setTestNow(now()->addHours(96));
        $second = $pos->recordCashSale($node, $posDevice, $cashier, [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ], 'cash', '22222222-2222-2222-2222-222222222222', $firstId);

        try {
            $pos->recordCashSale($node, $posDevice, $cashier, [
                ['product_variant_id' => $variant->id, 'quantity' => 1],
            ], 'manual_upi');
            $this->fail('UPI must be rejected offline.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        try {
            $pos->rejectRefund();
            $this->fail('Offline refunds must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $this->assertNotEmpty($pos->localTokens($node));
        $this->assertNotEmpty($pos->localKds($node));
        $this->assertSame(2, EdgeEvent::query()->count());
        $this->assertNotEquals($sale->payload['invoice_number'], $second->payload['invoice_number']);

        $expiredDevice = $nodes->attachDevice(
            $node,
            'POS-exp',
            'pos',
            'token-exp',
            ['pos.bill', 'pos.tender'],
            now()->subMinute(),
        );
        try {
            $pos->recordCashSale($node->fresh(), $expiredDevice, $cashier, [
                ['product_variant_id' => $variant->id, 'quantity' => 1],
            ], 'cash');
            $this->fail('Expired device grants must not bill.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('device', $exception->errors());
        }

        Carbon::setTestNow('2026-01-01 08:00:00');
        Carbon::setTestNow(now()->addHours(121));
        try {
            $pos->recordCashSale($node->fresh(), $posDevice, $cashier, [
                ['product_variant_id' => $variant->id, 'quantity' => 1],
            ], 'cash');
            $this->fail('Sales after 120 hours must stop.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('node', $exception->errors());
        }

        $this->actingAs($cashier, 'admin')
            ->withHeaders(['X-Device-Token' => 'token-pos'])
            ->getJson(route('edge.tokens'))
            ->assertOk();
        $this->actingAs($cashier, 'admin')
            ->withHeaders(['X-Device-Token' => 'token-kds'])
            ->getJson(route('edge.kds'))
            ->assertOk();
        $this->assertSame('kds', RegisteredDevice::query()->find($kdsDevice->registered_device_id)?->kind);
    }

    public function test_sync_reconcilies_crash_conflicts_and_revocation(): void
    {
        $cashier = User::factory()->cashier()->create(['outlet_id' => 1]);
        $owner = User::factory()->owner()->create(['outlet_id' => 1]);
        $variant = $this->makePurchasableVariant('8.00');
        $nodes = app(EdgeNodeService::class);
        $pos = app(EdgePosService::class);
        $sync = app(EdgeSyncService::class);
        $node = $nodes->provision(1);
        app(EdgeCatalogService::class)->refresh($node, [$variant->id => 2]);
        $device = $nodes->attachDevice($node, 'POS-2', 'pos', 'token-sync', ['pos.bill', 'pos.tender']);
        $nodes->disconnect($node);
        $node = $node->fresh();

        $eventA = $pos->recordCashSale($node, $device, $cashier, [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ], 'cash', 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa');
        $pos->recordCashSale($node, $device, $cashier, [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ], 'cash', 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb', $eventA->event_id);

        $nodes->enqueueInbox($node, 'cloud_sale', ['product_variant_id' => $variant->id, 'quantity' => 1]);
        $partial = $sync->sync($node->fresh(), 1);
        $this->assertSame(1, $partial['applied'] + $partial['conflicts']);
        $this->assertSame(1, EdgeOutbox::query()->where('status', 'pending')->count());

        $nodes->reconnect($node);
        $stats = $sync->sync($node->fresh());
        $this->assertGreaterThanOrEqual(1, $stats['applied'] + $stats['conflicts']);
        $this->assertSame(2, Order::query()->whereNotNull('client_event_id')->count());
        $this->assertSame(2, PaymentAttempt::query()->where('idempotency_key', 'like', 'edge-pay-%')->count());
        $this->assertSame(2, EdgeStockAllocation::query()->count());
        $this->assertSame(
            EdgeStockAllocation::query()->count(),
            EdgeStockAllocation::query()->distinct()->count('consume_key'),
        );

        EdgeOutbox::query()->update(['status' => 'pending']);
        $replay = $sync->sync($node->fresh());
        $this->assertGreaterThan(0, $replay['duplicates']);
        $this->assertSame(2, Order::query()->whereNotNull('client_event_id')->count());

        $this->actingAs($owner, 'admin')->get(route('administrator.edge-sync.index'))->assertOk()->assertSee('Outlet edge');
        $this->actingAs(User::factory()->waiter()->create(), 'admin')->get(route('administrator.edge-sync.index'))->assertForbidden();

        $nodes->enqueueInbox($node, 'revoke_device', ['edge_device_id' => $device->id]);
        $sync->applyInbox($node->fresh());
        $this->expectException(ValidationException::class);
        $nodes->authorize($node->fresh(), 'token-sync');
    }

    public function test_wave8_migration_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 3])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('edge_nodes'));
        $this->assertFalse(Schema::hasColumn('orders', 'client_event_id'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('edge_outbox'));
        app(TenantContext::class)->useDefault();
    }

    private function makePurchasableVariant(string $price): ProductVariant
    {
        $category = ProductCategory::factory()->create();
        $product = Product::factory()->create([
            'product_category_id' => $category->id,
            'is_active' => true,
            'is_available' => true,
        ]);

        return ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => 'Regular',
            'serving_size_value' => '300.000',
            'serving_size_unit' => ProductServingUnit::Milliliter,
            'price' => $price,
            'is_active' => true,
            'is_available' => true,
        ]);
    }
}
