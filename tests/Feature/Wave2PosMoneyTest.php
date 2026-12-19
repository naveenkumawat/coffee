<?php

namespace Tests\Feature;

use App\Enums\PaymentAttemptKind;
use App\Enums\PaymentStatus;
use App\Enums\ProductServingUnit;
use App\Models\CustomRole;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Permission;
use App\Models\PlatformUser;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\TenantEntitlement;
use App\Models\User;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Pos\PosBillingServiceInterface;
use App\Services\Tenant\TenantServiceInterface;
use App\Services\Till\TillSessionServiceInterface;
use App\Support\Tenant\TenantCache;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Wave2PosMoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_walk_in_split_tender_and_idempotent_capture(): void
    {
        $cashier = User::factory()->cashier()->create(['outlet_id' => 1]);
        $variant = $this->makePurchasableVariant('10.00');
        $till = app(TillSessionServiceInterface::class)->open($cashier, '100.00');

        $order = app(PosBillingServiceInterface::class)->createTicket($cashier, [
            'mode' => 'walk_in',
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ], $till);

        $payments = app(PaymentServiceInterface::class);
        $first = $payments->captureTender($order, $cashier, [
            'method' => 'cash',
            'amount' => '6.00',
            'idempotency_key' => 'tender-1',
            'till_session_id' => $till->id,
        ]);
        $again = $payments->captureTender($order, $cashier, [
            'method' => 'cash',
            'amount' => '6.00',
            'idempotency_key' => 'tender-1',
            'till_session_id' => $till->id,
        ]);
        $this->assertTrue($first->is($again));

        $payments->captureTender($order->fresh(), $cashier, [
            'method' => 'manual_upi',
            'amount' => $payments->remainingDue($order->fresh()),
            'idempotency_key' => 'tender-2',
            'till_session_id' => $till->id,
        ]);

        $this->assertSame('0.00', $payments->remainingDue($order->fresh()));
        $this->assertSame(PaymentStatus::Confirmed, $order->fresh()->payment_status);

        $this->expectException(ValidationException::class);
        $payments->refundTender($order->fresh(), $cashier, [
            'amount' => '1.00',
            'idempotency_key' => 'refund-denied',
        ]);
    }

    public function test_manager_refund_is_compensating_and_idempotent(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $variant = $this->makePurchasableVariant('20.00');
        $till = app(TillSessionServiceInterface::class)->open($manager, '50.00');
        $order = app(PosBillingServiceInterface::class)->createTicket($manager, [
            'mode' => 'quick',
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ], $till);
        $payments = app(PaymentServiceInterface::class);
        $payments->captureTender($order, $manager, [
            'method' => 'cash',
            'amount' => (string) $order->fresh()->total_amount,
            'idempotency_key' => 'pay-full',
            'till_session_id' => $till->id,
        ]);

        $refund = $payments->refundTender($order->fresh(), $manager, [
            'amount' => '5.00',
            'reason' => 'partial',
            'idempotency_key' => 'ref-1',
        ]);
        $dup = $payments->refundTender($order->fresh(), $manager, [
            'amount' => '5.00',
            'reason' => 'partial',
            'idempotency_key' => 'ref-1',
        ]);

        $this->assertTrue($refund->is($dup));
        $this->assertSame(PaymentAttemptKind::Refund, $refund->kind);
        $this->assertSame('5.00', $payments->refundedTotal($order->fresh()));
        $this->assertSame(1, $order->fresh()->paymentAttempts()->where('kind', 'capture')->count());
    }

    public function test_platform_agent_cannot_refund_or_tender(): void
    {
        $agent = PlatformUser::factory()->create();
        $this->assertFalse($agent->hasPermission('orders.refund'));
        $this->assertFalse($agent->hasPermission('pos.tender'));
    }

    public function test_custom_role_can_grant_extra_permission(): void
    {
        $permission = Permission::query()->where('key', 'orders.refund')->firstOrFail();
        $role = CustomRole::query()->create([
            'name' => 'Lead cashier',
            'slug' => 'lead-cashier',
            'base_role' => 'cashier',
        ]);
        $role->permissions()->attach($permission->id);
        $user = User::factory()->cashier()->create(['custom_role_id' => $role->id]);
        $this->assertTrue($user->hasPermission('orders.refund'));
    }

    public function test_cross_tenant_pos_ticket_is_hidden(): void
    {
        $home = User::factory()->manager()->create(['outlet_id' => 1]);
        $away = app(TenantServiceInterface::class)->onboard([
            'name' => 'Second Wave Cafe',
            'slug' => 'second-wave-cafe',
            'owner_name' => 'Ravi',
            'owner_email' => 'ravi@secondwave.test',
            'owner_password' => 'password123',
        ]);
        app(TenantContext::class)->set((int) $away['tenant']->id, (int) $away['outlet']->id);
        $variant = $this->makePurchasableVariant('8.00');
        $till = app(TillSessionServiceInterface::class)->open($away['owner'], '10.00');
        $ticket = app(PosBillingServiceInterface::class)->createTicket($away['owner'], [
            'mode' => 'takeaway',
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ], $till);

        app(TenantContext::class)->useDefault();
        $this->assertNull(Order::query()->find($ticket->id));
        $this->assertFalse($home->can('view', $ticket));
    }

    public function test_tenant_one_cache_keys_do_not_read_tenant_two_values(): void
    {
        Cache::put('product.public.catalog.version', 't1');
        app(TenantContext::class)->set(2, 2);
        Cache::put(TenantCache::key('product.public.catalog.version'), 't2');
        app(TenantContext::class)->useDefault();
        $this->assertSame('t1', Cache::get(TenantCache::key('product.public.catalog.version')));
        $this->assertSame('t1', Cache::get('product.public.catalog.version'));
    }

    public function test_till_close_is_idempotent_and_reconciles_cash(): void
    {
        $cashier = User::factory()->cashier()->create(['outlet_id' => 1]);
        $tills = app(TillSessionServiceInterface::class);
        $till = $tills->open($cashier, '20.00');
        $variant = $this->makePurchasableVariant('5.00');
        $order = app(PosBillingServiceInterface::class)->createTicket($cashier, [
            'mode' => 'walk_in',
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ], $till);
        app(PaymentServiceInterface::class)->captureTender($order, $cashier, [
            'method' => 'cash',
            'amount' => (string) $order->fresh()->total_amount,
            'idempotency_key' => 'cash-close',
            'till_session_id' => $till->id,
        ]);

        $closed = $tills->close($till, $cashier, '25.00');
        $again = $tills->close($closed, $cashier, '99.00');
        $this->assertSame('closed', $again->status);
        $this->assertSame('25.00', (string) $again->closing_cash);
    }

    public function test_cashier_http_cannot_open_administrator_and_can_open_pos(): void
    {
        $cashier = User::factory()->cashier()->create([
            'email' => 'pos@example.test',
            'password' => 'password',
            'outlet_id' => 1,
        ]);

        $this->post(route('administrator.login.store'), [
            'email' => 'pos@example.test',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->actingAs($cashier, 'admin')
            ->get(route('cashier.dashboard'))
            ->assertOk();
    }

    public function test_disabled_pos_entitlement_is_forbidden(): void
    {
        $cashier = User::factory()->cashier()->create(['outlet_id' => 1]);
        TenantEntitlement::query()->updateOrCreate(
            ['tenant_id' => 1, 'feature_key' => 'pos'],
            ['enabled' => false],
        );

        $this->actingAs($cashier, 'admin')
            ->post(route('cashier.till.open'), ['opening_cash' => '10'])
            ->assertForbidden();
    }

    public function test_wave2_migration_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('till_sessions'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('till_sessions'));
        $this->assertDatabaseHas('plans', ['slug' => 'starter']);
    }

    public function test_second_outlet_membership_is_independent(): void
    {
        $tenant = Tenant::query()->findOrFail(1);
        $second = app(TenantServiceInterface::class)->createOutlet($tenant, ['name' => 'Mall']);
        $this->assertSame(1, (int) $second->tenant_id);
        $this->assertGreaterThan(1, Outlet::query()->where('tenant_id', 1)->count());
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
