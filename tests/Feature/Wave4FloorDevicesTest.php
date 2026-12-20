<?php

namespace Tests\Feature;

use App\Enums\OrderPreparationStatus;
use App\Enums\PreparationStation;
use App\Enums\ProductServingUnit;
use App\Enums\WebsiteSettingKey;
use App\Models\CafeTable;
use App\Models\Ingredient;
use App\Models\IngredientBrand;
use App\Models\IngredientCategory;
use App\Models\InventoryLot;
use App\Models\OperationalNotification;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\Device\DeviceServiceInterface;
use App\Services\Dining\DiningSessionServiceInterface;
use App\Services\Floor\ReservationService;
use App\Services\Inventory\LotService;
use App\Services\Kiosk\KioskService;
use App\Services\OrderPreparation\OrderPreparationServiceInterface;
use App\Services\Print\PrintJobService;
use App\Services\Tenant\TenantServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Wave4FloorDevicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_kds_lifecycle_bump_recall_and_public_token_board_hides_pii(): void
    {
        $this->enableDining();
        $waiter = User::factory()->waiter()->create();
        $barista = User::factory()->barista()->create();
        $table = CafeTable::factory()->create(['is_active' => true]);
        $variant = $this->makePurchasableVariant();

        $dining = app(DiningSessionServiceInterface::class);
        $session = $dining->startSession($table, null, $waiter, ['guest_count' => 2]);
        $dining->addDraftItem($session, (int) $variant->id, 1, $waiter);
        $order = $dining->placeRound($session, $waiter);
        $this->assertGreaterThan(0, $order->preparations()->count());

        $ticket = $order->preparations()->first();
        $prep = app(OrderPreparationServiceInterface::class);
        $prep->transition($ticket, $barista, OrderPreparationStatus::Accepted);
        $prep->transition($ticket->fresh(), $barista, OrderPreparationStatus::Preparing);
        $bumped = $prep->bump($ticket->fresh(), $barista);
        $this->assertSame(OrderPreparationStatus::Ready, $bumped->status);
        $this->assertNotNull($bumped->bumped_at);

        $recalled = $prep->recall($bumped->fresh(), $barista);
        $this->assertSame(OrderPreparationStatus::Preparing, $recalled->status);
        $this->assertNotNull($recalled->recalled_at);

        $prep->markDelayed($recalled->fresh(), $barista, 5);
        $this->assertDatabaseHas('operational_notifications', ['type' => 'kds.ticket.delayed']);

        $this->actingAs($barista, 'admin')->get(route('kds.show', 'bar'))->assertOk();

        $board = $this->get(route('display.tokens.json'))->assertOk()->json('data');
        $this->assertNotEmpty($board);
        $this->assertArrayHasKey('token', $board[0]);
        $this->assertArrayNotHasKey('customer_phone', $board[0]);
        $this->get(route('display.tokens'))->assertOk()->assertDontSee('customer_phone');
    }

    public function test_kiosk_unpaid_never_reaches_kitchen_then_pay_releases_tickets(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $variant = $this->makePurchasableVariant();
        $issued = app(DeviceServiceInterface::class)->register('Front kiosk', 1, 'kiosk');

        $kiosk = app(KioskService::class);
        $order = $kiosk->place($manager, $issued['device'], [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ]);
        $this->assertSame(0, $order->preparations()->count());

        $paid = $kiosk->payAndRelease($order, $manager, 'kiosk-pay-1');
        $this->assertGreaterThan(0, $paid->preparations()->count());

        $this->actingAs($manager, 'admin')
            ->withHeaders(['X-Device-Token' => $issued['token']])
            ->getJson(route('kiosk.catalog'))
            ->assertOk();

        app(DeviceServiceInterface::class)->revoke($issued['device']);
        $this->actingAs($manager, 'admin')
            ->withHeaders(['X-Device-Token' => $issued['token']])
            ->getJson(route('kiosk.catalog'))
            ->assertUnauthorized();
    }

    public function test_captain_transfer_merge_split_and_reservation_conflict(): void
    {
        $this->enableDining();
        $waiter = User::factory()->waiter()->create();
        $a = CafeTable::factory()->create(['code' => 'A1', 'is_active' => true]);
        $b = CafeTable::factory()->create(['code' => 'B1', 'is_active' => true]);
        $c = CafeTable::factory()->create(['code' => 'C1', 'is_active' => true]);
        $variant = $this->makePurchasableVariant();
        $dining = app(DiningSessionServiceInterface::class);

        $first = $dining->startSession($a, null, $waiter, ['guest_count' => 2]);
        $dining->addDraftItem($first, (int) $variant->id, 1, $waiter);
        $dining->placeRound($first, $waiter);
        $moved = $dining->transferToTable($first->fresh(), $b, $waiter);
        $this->assertSame($b->id, (int) $moved->cafe_table_id);

        $second = $dining->startSession($a, null, $waiter, ['guest_count' => 2]);
        $dining->addDraftItem($second, (int) $variant->id, 1, $waiter);
        $dining->placeRound($second, $waiter);
        $merged = $dining->mergeInto($second->fresh(), $moved->fresh(), $waiter);
        $this->assertGreaterThan(1, $merged->orders()->count());

        $split = $dining->splitOrders(
            $merged->fresh(),
            $c,
            [(int) $merged->orders()->orderBy('id')->value('id')],
            $waiter,
        );
        $this->assertSame($c->id, (int) $split->cafe_table_id);

        Sanctum::actingAs($waiter);
        $this->postJson(route('api.v1.waiter.sessions.transfer', $split), [
            'cafe_table_id' => $a->id,
        ])->assertOk();

        $reservations = app(ReservationService::class);
        $start = now()->addHour();
        $end = now()->addHours(2);
        $reservations->book($a, [
            'guest_name' => 'Patel',
            'starts_at' => $start->toIso8601String(),
            'ends_at' => $end->toIso8601String(),
        ], $waiter);
        $this->expectException(ValidationException::class);
        $reservations->book($a, [
            'guest_name' => 'Other',
            'starts_at' => $start->copy()->addMinutes(15)->toIso8601String(),
            'ends_at' => $end->copy()->addHour()->toIso8601String(),
        ], $waiter);
    }

    public function test_print_retry_reprint_and_kds_channel_isolation(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $customer = User::factory()->create();
        $printer = app(DeviceServiceInterface::class)->register('Sim printer', 1, 'printer');
        $jobs = app(PrintJobService::class);

        $failed = $jobs->enqueue('kot', ['simulate_failure' => true, 'order_id' => 1], $printer['device'], $manager, 'kot-1');
        $this->assertSame('failed', $failed->status);
        $retried = $jobs->retry($failed);
        $this->assertSame('failed', $retried->status);

        $ok = $jobs->enqueue('receipt', ['simulate_failure' => false], $printer['device'], $manager, 'rec-1');
        $this->assertSame('sent', $ok->status);
        $dup = $jobs->enqueue('receipt', ['simulate_failure' => false], $printer['device'], $manager, 'rec-1');
        $this->assertTrue($ok->is($dup));
        $reprint = $jobs->reprint($ok, $manager);
        $this->assertSame($ok->id, (int) $reprint->reprint_of_id);

        $waiter = User::factory()->waiter()->create();
        $this->actingAs($waiter, 'admin')->get(route('floor.plan'))->assertOk();
        $this->actingAs($manager, 'admin')->get(route('kiosk.show'))->assertOk();
        $this->actingAs($customer, 'web')
            ->postJson('/broadcasting/auth', [
                'channel_name' => 'private-tenant.1.kds.bar',
                'socket_id' => '1234.5678',
            ])
            ->assertForbidden();

        $barista = User::factory()->barista()->create();
        auth()->guard('web')->forgetUser();
        $this->actingAs($barista, 'admin')
            ->postJson('/broadcasting/auth', [
                'channel_name' => 'private-tenant.1.kds.bar',
                'socket_id' => '1234.5678',
            ])
            ->assertOk();
        $this->actingAs($barista, 'admin')
            ->postJson('/broadcasting/auth', [
                'channel_name' => 'private-tenant.1.device.'.$printer['device']->id,
                'socket_id' => '1234.5678',
            ])
            ->assertForbidden();
    }

    public function test_expiry_notification_and_second_tenant_cannot_see_home_kds(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $ingredient = Ingredient::factory()->create([
            'ingredient_category_id' => IngredientCategory::factory(),
            'ingredient_brand_id' => IngredientBrand::factory(),
            'current_stock' => '2.000',
            'is_active' => true,
        ]);
        InventoryLot::query()->create([
            'ingredient_id' => $ingredient->id,
            'lot_code' => 'EXP1',
            'received_base_qty' => '2.000',
            'remaining_base_qty' => '2.000',
            'unit_cost' => '1.0000',
            'expires_on' => now()->subDay()->toDateString(),
            'status' => 'available',
        ]);
        app(LotService::class)->writeOffExpired($manager);
        $this->assertTrue(OperationalNotification::query()->where('type', 'inventory.lot.expired')->exists());

        $foreign = app(TenantServiceInterface::class)->onboard([
            'name' => 'Other Cafe',
            'slug' => 'other-cafe-floor',
            'owner_name' => 'Other Owner',
            'owner_email' => 'other-floor@example.test',
            'owner_password' => 'password',
        ]);
        $this->assertNotSame(1, (int) $foreign['tenant']->id);

        $homeBarista = User::factory()->barista()->create(['tenant_id' => 1]);
        $this->actingAs($homeBarista, 'admin')
            ->postJson('/broadcasting/auth', [
                'channel_name' => 'private-tenant.'.$foreign['tenant']->id.'.kds.bar',
                'socket_id' => '1234.5678',
            ])
            ->assertForbidden();
    }

    public function test_wave4_migration_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 4])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('print_jobs'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('print_jobs'));
    }

    protected function enableDining(): void
    {
        WebsiteSetting::query()->updateOrCreate(
            ['key' => WebsiteSettingKey::FulfilmentDineInEnabled->value],
            ['value' => '1'],
        );
        WebsiteSetting::query()->updateOrCreate(
            ['key' => WebsiteSettingKey::OrderingManualClosed->value],
            ['value' => '0'],
        );
    }

    protected function makePurchasableVariant(): ProductVariant
    {
        $category = ProductCategory::factory()->create();
        $product = Product::factory()->create([
            'product_category_id' => $category->id,
            'is_active' => true,
            'is_available' => true,
            'preparation_station' => PreparationStation::Bar,
        ]);

        return ProductVariant::factory()->withConsumableRecipe()->create([
            'product_id' => $product->id,
            'price' => '7.50',
            'is_active' => true,
            'is_available' => true,
            'serving_size_value' => '300.000',
            'serving_size_unit' => ProductServingUnit::Milliliter,
        ]);
    }
}
