<?php

namespace Tests\Feature;

use App\Enums\OrderFulfilmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PromotionDiscountType;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CustomerCrmProfile;
use App\Models\LoyaltyPointTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\StoreCreditTransaction;
use App\Models\User;
use App\Services\Crm\CrmAnalyticsService;
use App\Services\Crm\CrmService;
use App\Services\Feedback\VisitFeedbackService;
use App\Services\Loyalty\LoyaltyServiceInterface;
use App\Services\Marketing\MarketingAutomationService;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Privacy\CustomerPrivacyService;
use App\Services\Promotion\PromotionServiceInterface;
use App\Services\Tenant\TenantServiceInterface;
use App\Services\Wallet\StoreCreditService;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Wave5CrmMarketingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('loyalty.enabled', true);
        config()->set('loyalty.effective_at', null);
        config()->set('loyalty.earning.points_per_currency_unit', 1);
        config()->set('loyalty.earning.currency_unit', 1);
        config()->set('loyalty.earning.minimum_eligible_amount', 0);
    }

    public function test_acquisition_to_retention_lifecycle_and_ledgers_reconcile(): void
    {
        $customer = User::factory()->customer()->create();
        $privacy = app(CustomerPrivacyService::class);
        $privacy->recordConsent($customer, 'marketing', true);

        $order = $this->makeEligibleOrder($customer, [
            'taxable_amount' => '250.00',
            'subtotal' => '250.00',
            'total_amount' => '250.00',
        ]);
        $award = app(LoyaltyServiceInterface::class)->awardForOrder($order);
        $this->assertTrue($award['awarded']);
        $this->assertSame(250, $award['points']);
        $this->assertSame('silver', $customer->fresh()->loyaltyAccount?->tier);

        $expired = app(LoyaltyServiceInterface::class)->expirePoints($customer, 50, 'expire-1');
        $this->assertTrue($expired['expired']);
        $again = app(LoyaltyServiceInterface::class)->expirePoints($customer, 50, 'expire-1');
        $this->assertSame($expired['transaction_id'], $again['transaction_id']);

        $wallet = app(StoreCreditService::class);
        $wallet->credit($customer, '40.00', 'credit-1', 'store_credit');
        $wallet->credit($customer, '40.00', 'credit-1', 'store_credit');
        $this->assertSame('40.00', $wallet->account($customer)->balance);
        $wallet->debit($customer, '15.00', 'debit-1');
        $wallet->credit($customer, '25.00', 'member-1', 'membership');
        try {
            $wallet->debit($customer, '30.00', 'debit-over');
            $this->fail('Store credit overdraft must be rejected.');
        } catch (ValidationException) {
            $this->assertSame('25.00', $wallet->account($customer)->fresh()->balance);
        }

        $issued = $wallet->issueGiftCard('10.00', $customer);
        $redeemed = $wallet->redeemGiftCard($issued['code'], '4.00', 'gc-1');
        $this->assertSame('6.00', $redeemed->fresh()->balance);
        $this->assertTrue($wallet->redeemGiftCard($issued['code'], '4.00', 'gc-1')->is($redeemed->fresh()));

        $feedback = app(VisitFeedbackService::class)->submit($customer, $order, 3, 'Cold drink');
        $this->assertNotNull($feedback->support_ticket_id);
        $happy = app(VisitFeedbackService::class)->submit($customer, $order, 9, 'Great');
        $this->assertNull($happy->support_ticket_id);

        $marketing = app(MarketingAutomationService::class);
        $first = $marketing->runBirthday($customer);
        $second = $marketing->runBirthday($customer);
        $this->assertNotNull($first);
        $this->assertTrue($first->is($second));
        $marketing->runAnniversary($customer);

        $cart = Cart::factory()->create(['customer_id' => $customer->id]);
        CartItem::factory()->create(['cart_id' => $cart->id, 'quantity' => 1]);
        $this->assertNotNull($marketing->runAbandonedCart($customer));

        CustomerCrmProfile::query()->updateOrCreate(
            ['customer_id' => $customer->id],
            ['rfm_recency_days' => 90, 'rfm_frequency' => 1, 'rfm_monetary' => '10.00', 'rfm_segment' => 'lapsed'],
        );
        $this->assertNotNull($marketing->runWinBack($customer));

        $snapshot = app(CrmService::class)->customer360($customer);
        $this->assertSame($customer->id, $snapshot['customer_id']);
        $this->assertArrayHasKey('upsell', $snapshot);

        $export = $privacy->export($customer);
        $this->assertSame($customer->email, $export['customer']['email']);

        $account = $customer->fresh()->loyaltyAccount;
        $ledger = (int) LoyaltyPointTransaction::query()->where('customer_id', $customer->id)->sum('points');
        $this->assertSame((int) $account->available_points, $ledger);

        $credits = StoreCreditTransaction::query()
            ->whereHas('storeCreditAccount', fn ($q) => $q->where('customer_id', $customer->id)->where('kind', 'store_credit'))
            ->get();
        $net = $credits->reduce(function (string $carry, StoreCreditTransaction $txn): string {
            return $txn->type === 'credit'
                ? bcadd($carry, (string) $txn->amount, 2)
                : bcsub($carry, (string) $txn->amount, 2);
        }, '0.00');
        $this->assertSame('25.00', $net);
        $this->assertSame('25.00', $wallet->account($customer)->fresh()->balance);

        $analytics = app(CrmAnalyticsService::class)->snapshot();
        $this->assertArrayHasKey('clv', $analytics);
        $this->assertGreaterThan(0, $analytics['dispatches']);
    }

    public function test_bogo_conflicts_with_non_stackable_percentage(): void
    {
        $product = Product::factory()->create(['product_category_id' => ProductCategory::factory()]);
        $items = [[
            'product_id' => $product->id,
            'product_category_id' => $product->product_category_id,
            'quantity' => 2,
            'unit_price' => '10.00',
            'line_subtotal' => '20.00',
        ]];

        Promotion::factory()->automatic()->create([
            'name' => 'BOGO cups',
            'mechanic' => 'bogo',
            'stackable' => false,
            'priority' => 1,
            'discount_type' => PromotionDiscountType::Percentage,
            'discount_value' => 0,
        ]);
        Promotion::factory()->automatic()->percentage(50)->create([
            'name' => 'Half off',
            'mechanic' => 'standard',
            'stackable' => false,
            'priority' => 5,
        ]);

        $result = app(PromotionServiceInterface::class)->evaluate([
            'items' => $items,
            'fulfilment' => OrderFulfilmentMethod::Takeaway,
        ]);
        $this->assertCount(1, $result['discounts']);
        $this->assertSame('10.00', $result['discount_total']);
    }

    public function test_stackable_bundle_and_percentage_apply_together(): void
    {
        $category = ProductCategory::factory()->create();
        $a = Product::factory()->create(['product_category_id' => $category->id]);
        $b = Product::factory()->create(['product_category_id' => $category->id]);
        $bundle = Promotion::factory()->automatic()->fixed(3)->create([
            'name' => 'Bundle deal',
            'mechanic' => 'bundle',
            'stackable' => true,
            'priority' => 10,
        ]);
        $bundle->products()->attach([$a->id, $b->id]);
        Promotion::factory()->automatic()->percentage(10)->create([
            'name' => 'Stack ten',
            'mechanic' => 'standard',
            'stackable' => true,
            'priority' => 1,
        ]);

        $result = app(PromotionServiceInterface::class)->evaluate([
            'items' => [
                ['product_id' => $a->id, 'product_category_id' => $category->id, 'quantity' => 1, 'unit_price' => '10.00', 'line_subtotal' => '10.00'],
                ['product_id' => $b->id, 'product_category_id' => $category->id, 'quantity' => 1, 'unit_price' => '10.00', 'line_subtotal' => '10.00'],
            ],
            'fulfilment' => OrderFulfilmentMethod::Takeaway,
        ]);
        $this->assertCount(2, $result['discounts']);
        $this->assertSame('5.00', $result['discount_total']);
    }

    public function test_full_refund_reverses_loyalty_award(): void
    {
        $customer = User::factory()->customer()->create();
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'fulfilment_method' => OrderFulfilmentMethod::Takeaway,
            'subtotal' => '20.00',
            'discount_total' => '0.00',
            'taxable_amount' => '20.00',
            'tax_amount' => '0.00',
            'total_amount' => '20.00',
            'dining_session_id' => null,
        ]);

        $payments = app(PaymentServiceInterface::class);
        $payments->captureTender($order, $manager, [
            'method' => 'cash',
            'amount' => '20.00',
            'idempotency_key' => 'cap-wave5',
        ]);
        $order->forceFill([
            'status' => OrderStatus::Completed,
            'completed_at' => now(),
        ])->save();

        $award = app(LoyaltyServiceInterface::class)->awardForOrder($order->fresh());
        $this->assertTrue($award['awarded']);
        $this->assertSame(20, (int) $customer->fresh()->loyaltyAccount->available_points);

        $payments->refundTender($order->fresh(), $manager, [
            'amount' => '20.00',
            'idempotency_key' => 'ref-wave5',
            'reason' => 'full',
        ]);

        $this->assertSame(0, (int) $customer->fresh()->loyaltyAccount->available_points);
    }

    public function test_marketing_opt_out_blocks_dispatch(): void
    {
        $customer = User::factory()->customer()->create();
        $privacy = app(CustomerPrivacyService::class);
        $privacy->recordConsent($customer, 'marketing', false);
        $this->assertFalse($privacy->hasConsent($customer));
        $this->expectException(ValidationException::class);
        app(MarketingAutomationService::class)->runBirthday($customer);
    }

    public function test_gift_card_cannot_redeem_across_tenants(): void
    {
        $home = User::factory()->customer()->create();
        $wallet = app(StoreCreditService::class);
        $issued = $wallet->issueGiftCard('8.00', $home);

        $away = app(TenantServiceInterface::class)->onboard([
            'name' => 'Other Cafe CRM',
            'slug' => 'other-cafe-crm',
            'owner_name' => 'Other Owner',
            'owner_email' => 'other-crm@example.test',
            'owner_password' => 'password',
        ]);
        app(TenantContext::class)->set((int) $away['tenant']->id, (int) $away['outlet']->id);
        try {
            $wallet->redeemGiftCard($issued['code'], '1.00', 'gc-away');
            $this->fail('Cross-tenant gift card redeem must be denied.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        } finally {
            app(TenantContext::class)->useDefault();
        }
    }

    public function test_admin_crm_surfaces_and_waiter_denied(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = User::factory()->customer()->create();
        app(CrmService::class)->refreshRfm($customer);

        $this->actingAs($manager, 'admin')
            ->get(route('administrator.crm.index'))
            ->assertOk()
            ->assertSee('Customer 360');

        $this->actingAs($manager, 'admin')
            ->get(route('administrator.crm.show', $customer))
            ->assertOk();

        $waiter = User::factory()->waiter()->create();
        $this->actingAs($waiter, 'admin')
            ->get(route('administrator.crm.index'))
            ->assertForbidden();
    }

    public function test_wave5_migration_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('marketing_dispatches'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('customer_crm_profiles'));
        $this->assertTrue(Schema::hasColumn('loyalty_accounts', 'tier'));
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    protected function makeEligibleOrder(User $customer, array $attrs = []): Order
    {
        return Order::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'status' => OrderStatus::Completed,
            'payment_status' => PaymentStatus::Confirmed,
            'fulfilment_method' => OrderFulfilmentMethod::Takeaway,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'taxable_amount' => '100.00',
            'tax_amount' => '0.00',
            'total_amount' => '100.00',
            'completed_at' => now(),
            'payment_confirmed_at' => now(),
            'dining_session_id' => null,
        ], $attrs));
    }
}
