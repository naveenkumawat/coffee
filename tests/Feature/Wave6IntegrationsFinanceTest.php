<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Models\ChannelListing;
use App\Models\IntegrationConnection;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Aggregator\AggregatorInboxService;
use App\Services\Finance\AccountingExportService;
use App\Services\Finance\GstEinvoiceService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\SettlementService;
use App\Services\Integration\IntegrationRegistry;
use App\Services\Menu\CatalogPushService;
use App\Services\Menu\ChannelMenuService;
use App\Services\Menu\ComboService;
use App\Services\Messaging\SimulatedMessagingAdapter;
use App\Services\Tenant\TenantServiceInterface;
use App\Services\Wallet\StoreCreditService;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Wave6IntegrationsFinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_gift_card_replay_a_b_a_does_not_double_debit(): void
    {
        $customer = User::factory()->customer()->create();
        $wallet = app(StoreCreditService::class);
        $issued = $wallet->issueGiftCard('10.00', $customer);
        $wallet->redeemGiftCard($issued['code'], '3.00', 'gc-a');
        $wallet->redeemGiftCard($issued['code'], '2.00', 'gc-b');
        $replay = $wallet->redeemGiftCard($issued['code'], '3.00', 'gc-a');
        $this->assertSame('5.00', $replay->fresh()->balance);
        $this->assertDatabaseCount('gift_card_redemptions', 2);
    }

    public function test_channel_combo_and_ho_push_conflict(): void
    {
        $category = ProductCategory::factory()->create();
        $combo = Product::factory()->create(['product_category_id' => $category->id, 'is_available' => true, 'is_active' => true]);
        $drink = Product::factory()->create(['product_category_id' => $category->id, 'is_available' => true, 'is_active' => true]);
        $food = Product::factory()->create(['product_category_id' => $category->id, 'is_available' => true, 'is_active' => true]);
        $combos = app(ComboService::class);
        $combos->attach($combo, $drink);
        $combos->attach($combo, $food);
        $combos->assertComponentsAvailable($combo);

        $menus = app(ChannelMenuService::class);
        $menus->upsert($combo, 'pwa', ['price' => '15.00', 'outlet_id' => 1]);
        $menus->upsert($combo, 'aggregator:simulated', ['price' => '18.00', 'outlet_id' => 1, 'is_available' => false]);
        $this->assertSame('15.00', $menus->priceFor($combo, 'pwa'));
        $this->assertFalse($menus->isAvailable($combo, 'aggregator:simulated'));

        $pusher = app(CatalogPushService::class);
        $version = $pusher->publish();
        $mall = app(TenantServiceInterface::class)->createOutlet(Tenant::query()->findOrFail(1), ['name' => 'Mall']);
        $this->assertSame('applied', $pusher->pushToOutlet($version, $mall)->status);

        $version->forceFill(['created_at' => now()->subMinute()])->save();
        $menus->upsert($combo, 'pwa', ['price' => '19.00', 'outlet_id' => $mall->id]);
        ChannelListing::query()->where('outlet_id', $mall->id)->update(['updated_at' => now()]);
        $this->assertSame('conflict', $pusher->pushToOutlet($version->fresh(), $mall)->status);
    }

    public function test_aggregator_signed_ingest_lifecycle_and_invalid_signature(): void
    {
        $registry = app(IntegrationRegistry::class);
        $connection = $registry->register('simulated_aggregator', 'orders', 'agg-secret');
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $payload = ['partner_order_id' => 'Z-100', 'payout_amount' => '40.00', 'status' => 'received'];
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '{}';
        $sig = hash_hmac('sha256', $raw, 'agg-secret');

        $inbox = app(AggregatorInboxService::class);
        $first = $inbox->ingest($connection, $raw, $sig, $payload);
        $again = $inbox->ingest($connection, $raw, $sig, $payload);
        $this->assertTrue($first->is($again));

        $accepted = $inbox->accept($first, $manager);
        $this->assertNotNull($accepted->order_id);
        $this->assertSame(OrderStatus::Accepted, $accepted->order?->status);

        $cancelled = $inbox->ingest($connection, $raw, $sig, array_merge($payload, ['status' => 'cancelled']));
        $this->assertSame('cancelled', $cancelled->status);

        try {
            $inbox->ingest($connection, $raw, 'bad', $payload);
            $this->fail('Invalid signature must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_settlement_discrepancy_balanced_journals_and_retry(): void
    {
        $attempt = PaymentAttempt::factory()->create(['amount' => '12.00', 'status' => PaymentAttemptStatus::Confirmed]);
        $settlement = app(SettlementService::class)->reconcile('razorpay_simulated', 'batch-1', '20.00', [
            ['reference_type' => 'payment_attempt', 'reference_id' => $attempt->id, 'amount' => '12.00', 'fee_amount' => '0.40'],
            ['reference_type' => 'payment_attempt', 'reference_id' => 999999, 'amount' => '8.00'],
        ]);
        $this->assertSame('discrepancy', $settlement->status);

        $ledger = app(LedgerService::class);
        $sale = $ledger->recordSale('118.00', '18.00', 'sale-1');
        $this->assertTrue($sale->is($ledger->recordSale('118.00', '18.00', 'sale-1')));
        $ledger->recordExpense('Milk Co', '10.00', 'exp-1');
        $sum = '0.00';
        foreach ($ledger->trialBalance() as $balance) {
            $sum = bcadd($sum, $balance, 2);
        }
        $this->assertSame('0.00', $sum);

        try {
            $ledger->post('bad', [['code' => '5100', 'debit' => '5.00'], ['code' => '2000', 'credit' => '1.00']], 'unbalanced');
            $this->fail('Unbalanced journal must fail.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $job = app(IntegrationRegistry::class)->enqueue('sync', ['fail' => true], 'job-1');
        $first = app(IntegrationRegistry::class)->process($job);
        $this->assertSame('retrying', $first->status);
        $this->assertSame('completed', app(IntegrationRegistry::class)->process($first->fresh())->status);

        $order = Order::factory()->create(['status' => OrderStatus::Completed, 'total_amount' => '50.00']);
        $this->assertSame('simulated_pending', app(GstEinvoiceService::class)->prepare($order)->status);
        $this->assertSame('tally_simulated', app(AccountingExportService::class)->exportSimulatedTally()->adapter);
        $msg = app(SimulatedMessagingAdapter::class)->send('whatsapp', ['template' => 'e-bill'], 'msg-1');
        $this->assertTrue(app(SimulatedMessagingAdapter::class)->send('whatsapp', ['template' => 'e-bill'], 'msg-1')->is($msg));
    }

    public function test_aggregator_webhook_http_and_admin_integrations(): void
    {
        app(IntegrationRegistry::class)->register('simulated_aggregator', 'orders', 'hook-secret');
        $payload = ['partner_order_id' => 'S-9', 'payout_amount' => '9.00'];
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '{}';
        $this->call('POST', route('api.webhooks.aggregators.simulated'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Simulated-Signature' => hash_hmac('sha256', $raw, 'hook-secret'),
        ], $raw)->assertOk()->assertJsonPath('ok', true);

        $manager = User::factory()->manager()->create();
        $this->actingAs($manager, 'admin')->get(route('administrator.integrations.index'))->assertOk();
        $waiter = User::factory()->waiter()->create();
        $this->actingAs($waiter, 'admin')->get(route('administrator.integrations.index'))->assertForbidden();
    }

    public function test_cross_tenant_connection_is_hidden(): void
    {
        app(IntegrationRegistry::class)->register('simulated_aggregator', 'orders', 'home-secret');
        $away = app(TenantServiceInterface::class)->onboard([
            'name' => 'Other Cafe Wave6',
            'slug' => 'other-cafe-wave6',
            'owner_name' => 'Other Owner',
            'owner_email' => 'other-wave6@example.test',
            'owner_password' => 'password',
        ]);
        app(TenantContext::class)->set((int) $away['tenant']->id, (int) $away['outlet']->id);
        $this->assertSame(0, IntegrationConnection::query()->count());
        app(TenantContext::class)->useDefault();
        $this->assertSame(1, IntegrationConnection::query()->count());
    }

    public function test_wave6_migration_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('journal_entries'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('gift_card_redemptions'));
    }
}
