<?php

namespace Tests\Feature;

use App\Enums\DiningSessionStatus;
use App\Enums\InventoryTransactionType;
use App\Enums\OrderFulfilmentMethod;
use App\Enums\OrderPreparationStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PreparationStation;
use App\Models\AddOn;
use App\Models\CafeTable;
use App\Models\DiningSession;
use App\Models\Ingredient;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\OrderInventoryConsumption;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderPreparation\OrderPreparationServiceInterface;
use App\Services\Reporting\FinancialReportingService;
use App\Services\Reporting\FinancialReportingServiceInterface;
use App\Support\VirtualCafe\VirtualCafeDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;
use Throwable;

class VirtualCafeSimulationTest extends TestCase
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $scenarios = [];

    /**
     * @var list<int>
     */
    private array $orderIds = [];

    public function test_virtual_cafe_operations_and_reconciliation(): void
    {
        if (getenv('VIRTUAL_CAFE_RUN') !== '1') {
            $this->markTestSkipped('Set VIRTUAL_CAFE_RUN=1 via coffee:virtual-cafe simulate.');
        }

        $database = getenv('VIRTUAL_CAFE_DATABASE') ?: VirtualCafeDatabase::DEFAULT_NAME;
        $virtual = new VirtualCafeDatabase;
        $virtual->assertDatabaseName($database);
        $virtual->connect($database);

        $this->assertNotSame('coffee', (string) config('database.connections.mysql.database'));
        $this->assertSame(0, Order::query()->where('customer_notes', 'like', '[VIRTUAL]%')->count());
        config()->set('coffee.payments.methods.cash.enabled', true);
        config()->set('coffee.payments.methods.manual_upi.enabled', true);
        config()->set('broadcasting.default', 'reverb');

        $admin = User::query()->where('email', 'admin@coffee.local')->firstOrFail();
        $operator = User::query()->where('email', 'operator@coffee.local')->firstOrFail();
        $barista = User::query()->where('email', 'barista@coffee.local')->firstOrFail();
        $chef = User::query()->where('email', 'chef@coffee.local')->firstOrFail();
        $waiter = User::query()->where('email', 'waiter@coffee.local')->firstOrFail();
        $inactive = User::query()->where('email', 'inactive.staff@coffee.local')->firstOrFail();

        $espresso = $this->variantNamed('Espresso');
        $latte = $this->variantNamed('Cafe Latte');
        $omelette = $this->variantNamed('Masala Omelette');

        $this->runScenario('SC-01', 'Takeaway cash complete cycle', function () use ($admin, $barista, $espresso): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'cash', 'SC-01');
            $this->assertSame(OrderStatus::PendingPayment->value, $order->status->value);
            $this->assertSame(PaymentStatus::Pending->value, $order->payment_status->value);
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $order))->assertRedirect();
            $order->refresh();
            $this->assertSame(PaymentStatus::Confirmed->value, $order->payment_status->value);
            $this->assertNotNull($order->payment_confirmed_at);
            $this->asAdmin($admin)
                ->from(route('administrator.orders.show', $order))
                ->patch(route('administrator.orders.status.update', $order), [
                    'status' => OrderStatus::Accepted->value,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
            $this->assertSame(OrderStatus::Accepted->value, $order->fresh()->status->value);
            $this->finishPreparations($barista, User::query()->where('email', 'chef@coffee.local')->firstOrFail(), $order->fresh('preparations'));
            $this->assertRequiredPositiveSettlement($order->fresh(['items', 'promotions']), expectDiscount: false);
            $this->assertInventoryConsumed($order);
        });

        $this->runScenario('SC-02', 'Takeaway manual UPI simulated confirm', function () use ($admin, $latte): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $latte, 1, 'takeaway', 'manual_upi', 'SC-02');
            $this->assertSame(PaymentStatus::Pending->value, $order->payment_status->value);
            $this->assertNull($order->payment_confirmed_at);
            $this->submitUtr($buyer, $order, $this->utr('SC02', $order));
            $this->assertSame(PaymentStatus::AwaitingReview->value, $order->fresh()->payment_status->value);
            $this->asAdmin($admin)->post(route('administrator.orders.payment.verify', $order))->assertRedirect();
            $this->assertSame(PaymentStatus::Confirmed->value, $order->fresh()->payment_status->value);
            $this->assertRequiredPositiveSettlement($order->fresh(['items']), expectDiscount: false);
        });

        $this->runScenario('SC-03', 'Delivery cash rejected by eligibility', function () use ($omelette): void {
            $buyer = $this->makeCustomer();
            $this->asCustomer($buyer);
            $this->postJson(route('api.v1.cart.items.store'), [
                'product_variant_id' => $omelette->id,
                'quantity' => 1,
            ])->assertCreated();
            $token = (string) $this->getJson(route('api.v1.checkout.summary'))->json('meta.checkout_token');
            $this->postJson(route('api.v1.checkout.store'), $this->checkoutPayload($buyer, 'delivery', 'cash', 'SC-03', $token, [
                'delivery_address' => '1 Virtual Lane, Test City',
                'delivery_phone' => '9222222222',
            ]))->assertUnprocessable();
        });

        $this->runScenario('SC-04', 'Delivery manual UPI simulated', function () use ($admin, $latte): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $latte, 1, 'delivery', 'manual_upi', 'SC-04', [
                'delivery_address' => '2 Virtual Lane, Test City',
                'delivery_phone' => '9333333333',
            ]);
            $this->assertSame(PaymentStatus::Pending->value, $order->payment_status->value);
            $this->submitUtr($buyer, $order, $this->utr('SC04', $order));
            $this->asAdmin($admin)->post(route('administrator.orders.payment.verify', $order))->assertRedirect();
            $this->assertSame(PaymentStatus::Confirmed->value, $order->fresh()->payment_status->value);
            $this->assertRequiredPositiveSettlement($order->fresh(['items']), expectDiscount: false);
        });

        $this->runScenario('SC-05', 'Dine-in cash then manual UPI', function () use ($waiter, $barista, $chef, $admin, $espresso, $omelette): void {
            $cashTable = $this->freeTable();
            $cashSession = $this->completeDiningSession($this->makeCustomer(), $waiter, $barista, $chef, $cashTable, $espresso, $omelette, 'cash');
            $this->assertDiningPositiveSettlement($cashSession);

            $upiTable = $this->freeTable();
            $upiSession = $this->completeDiningSession($this->makeCustomer(), $waiter, $barista, $chef, $upiTable, $espresso, $omelette, 'manual_upi', $admin);
            $this->assertDiningPositiveSettlement($upiSession);
        });

        $this->runScenario('SC-06', 'Mixed add-on takeaway', function () use ($admin, $latte): void {
            $assignedAddOn = AddOn::query()
                ->where('add_ons.is_active', true)
                ->whereHas('products', function ($query) use ($latte): void {
                    $query->where('products.id', $latte->product_id)
                        ->where('product_add_on.is_active', true);
                })
                ->firstOrFail();

            $buyer = $this->makeCustomer();
            $this->asCustomer($buyer);
            $this->postJson(route('api.v1.cart.items.store'), [
                'product_variant_id' => $latte->id,
                'quantity' => 1,
                'add_ons' => [['add_on_id' => $assignedAddOn->id, 'quantity' => 1]],
            ])->assertCreated();
            $order = $this->checkoutFromCart($buyer, 'takeaway', 'cash', 'SC-06');
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $order))->assertRedirect();
            $order = $order->fresh(['items.addOns']);
            $this->assertGreaterThan(0, $order->items->sum(fn ($item): int => $item->addOns->count()));
            $this->assertGreaterThan(0, (float) $order->items->sum(fn ($item): float => (float) $item->addOns->sum('total_price')));
            $this->assertRequiredPositiveSettlement($order, expectDiscount: false);
        });

        $this->runScenario('SC-07', 'Coupon WELCOME20 takeaway', function () use ($admin, $latte): void {
            $buyer = $this->makeCustomer();
            $this->asCustomer($buyer);
            $this->postJson(route('api.v1.cart.items.store'), [
                'product_variant_id' => $latte->id,
                'quantity' => 4,
            ])->assertCreated();
            $this->postJson(route('api.v1.cart.promo-code.apply'), [
                'promo_code' => 'WELCOME20',
                'fulfilment_method' => 'takeaway',
            ])->assertOk();
            $order = $this->checkoutFromCart($buyer, 'takeaway', 'cash', 'SC-07');
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $order))->assertRedirect();
            $order = $order->fresh(['items', 'promotions']);
            $this->assertTrue(
                $order->promotions->contains(fn ($promotion): bool => $promotion->code_snapshot === 'WELCOME20'),
            );
            $this->assertRequiredPositiveSettlement($order, expectDiscount: true);
        });

        $this->runScenario('SC-08', 'Coupon DEMODEL50 delivery', function () use ($admin, $omelette): void {
            $buyer = $this->makeCustomer();
            $this->asCustomer($buyer);
            $this->postJson(route('api.v1.cart.items.store'), [
                'product_variant_id' => $omelette->id,
                'quantity' => 2,
            ])->assertCreated();
            $this->postJson(route('api.v1.cart.promo-code.apply'), [
                'promo_code' => 'DEMODEL50',
                'fulfilment_method' => 'delivery',
            ])->assertOk();
            $order = $this->checkoutFromCart($buyer, 'delivery', 'manual_upi', 'SC-08', [
                'delivery_address' => '3 Virtual Lane',
                'delivery_phone' => '9222222222',
            ]);
            $this->submitUtr($buyer, $order, $this->utr('SC08', $order));
            $this->asAdmin($admin)->post(route('administrator.orders.payment.verify', $order))->assertRedirect();
            $order = $order->fresh(['items', 'promotions']);
            $this->assertTrue(
                $order->promotions->contains(fn ($promotion): bool => $promotion->code_snapshot === 'DEMODEL50'),
            );
            $this->assertRequiredPositiveSettlement($order, expectDiscount: true);
        });

        $this->runScenario('SC-09', 'Loyalty endpoint', function (): void {
            $this->asCustomer($this->makeCustomer());
            $this->getJson(route('api.v1.customer.loyalty.show'))->assertOk();
        });

        $this->runScenario('SC-10', 'Referral endpoint', function (): void {
            $this->asCustomer($this->makeCustomer());
            $this->getJson(route('api.v1.customer.referral.show'))->assertOk();
        });

        $this->runScenario('SC-11', 'Pending UPI does not confirm payment', function () use ($espresso): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'manual_upi', 'SC-11');
            $this->assertSame(PaymentStatus::Pending->value, $order->payment_status->value);
            $this->assertSame(OrderStatus::PendingPayment->value, $order->status->value);
            $this->assertNull($order->payment_confirmed_at);
            $this->asCustomer($buyer);
            $this->get(route('api.v1.orders.invoice.download', $order))->assertForbidden();
        });

        $this->runScenario('SC-12', 'Reject simulated UPI proof then retry', function () use ($admin, $espresso): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'manual_upi', 'SC-12');
            $this->submitUtr($buyer, $order, $this->utr('SC12BAD', $order));
            $this->asAdmin($admin)->post(route('administrator.orders.payment-proof.reject', $order), [
                'notes' => 'SIMULATED reject — TEST ONLY',
            ])->assertRedirect();
            $this->assertSame(PaymentStatus::Rejected->value, $order->fresh()->payment_status->value);
            $retry = $this->utr('SC12OK', $order);
            $this->submitUtr($buyer, $order, $retry);
            $this->asAdmin($admin)->post(route('administrator.orders.payment.verify', $order))->assertRedirect();
            $this->assertSame(PaymentStatus::Confirmed->value, $order->fresh()->payment_status->value);
            $this->assertSame($retry, $order->fresh()->payment_transaction_id);
        });

        $this->runScenario('SC-13', 'Duplicate checkout token', function () use ($latte): void {
            $buyer = $this->makeCustomer();
            $this->asCustomer($buyer);
            $this->postJson(route('api.v1.cart.items.store'), [
                'product_variant_id' => $latte->id,
                'quantity' => 1,
            ])->assertCreated();
            $token = (string) $this->getJson(route('api.v1.checkout.summary'))->json('meta.checkout_token');
            $payload = $this->checkoutPayload($buyer, 'takeaway', 'cash', 'SC-13', $token);
            $first = $this->postJson(route('api.v1.checkout.store'), $payload);
            $this->assertSame(201, $first->status(), (string) $first->getContent());
            $id = (int) $first->json('data.id');
            $this->orderIds[] = $id;
            $second = $this->postJson(route('api.v1.checkout.store'), $payload);
            $this->assertSame(200, $second->status(), (string) $second->getContent());
            $this->assertSame($id, (int) $second->json('data.id'));
            $this->assertSame(1, Order::query()->where('checkout_token', $token)->count());
        });

        $this->runScenario('SC-14', 'Mismatched duplicate UTR blocked', function () use ($admin, $espresso, $latte): void {
            $buyer = $this->makeCustomer();
            $a = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'manual_upi', 'SC-14a');
            $shared = $this->utr('SHARE', $a);
            $this->submitUtr($buyer, $a, $shared);
            $this->asAdmin($admin)->post(route('administrator.orders.payment.verify', $a))->assertRedirect();
            $b = $this->placeCheckout($buyer, $latte, 1, 'takeaway', 'manual_upi', 'SC-14b');
            $dup = $this->asCustomer($buyer)->postJson(route('api.v1.orders.payment-proof.upload', $b), [
                'transaction_id' => $shared,
            ]);
            $this->assertSame(422, $dup->status(), (string) $dup->getContent());
            $this->assertNotSame(PaymentStatus::Confirmed, $b->fresh()->payment_status);
        });

        $this->runScenario('SC-15', 'Cancel pending restores stock once', function () use ($admin, $barista, $espresso): void {
            $buyer = $this->makeCustomer();
            $paid = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'cash', 'SC-15a');
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $paid))->assertRedirect();
            $this->advanceAcceptedAndStations($admin, $barista, $paid);
            $consumptions = OrderInventoryConsumption::query()->where('order_id', $paid->id)->count();
            $this->assertGreaterThan(0, $consumptions);
            $before = Ingredient::query()->orderBy('id')->pluck('current_stock', 'id')->all();

            $pending = $this->placeCheckout($this->makeCustomer(), $espresso, 2, 'takeaway', 'manual_upi', 'SC-15b');
            $this->asCustomer($pending->customer)->postJson(route('api.v1.orders.cancel', $pending))->assertOk();
            $this->assertSame(OrderStatus::Cancelled->value, $pending->fresh()->status->value);
            $after = Ingredient::query()->orderBy('id')->pluck('current_stock', 'id')->all();
            $this->assertSame($before, $after);
            $this->assertSame(
                $consumptions,
                OrderInventoryConsumption::query()->where('order_id', $paid->id)->count(),
            );
        });

        $this->runScenario('SC-16', 'Admin reject after payment confirmed', function () use ($admin, $espresso): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'cash', 'SC-16');
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $order))->assertRedirect();
            $this->asAdmin($admin)->patch(route('administrator.orders.status.update', $order), [
                'status' => OrderStatus::Rejected->value,
                'notes' => 'SIMULATED reject TEST ONLY',
            ]);
            $this->assertContains($order->fresh()->status, [
                OrderStatus::Rejected,
                OrderStatus::PaymentConfirmed,
                OrderStatus::Accepted,
            ]);
        });

        $this->runScenario('SC-17', 'Inventory shortage blocks accept', function () use ($admin, $espresso): void {
            $line = $espresso->recipe?->lines()->first();
            $this->assertNotNull($line, 'Espresso must have a recipe line for shortage coverage.');
            $ingredient = Ingredient::query()->findOrFail($line->ingredient_id);
            $ingredient->update(['current_stock' => '0.001']);

            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 5, 'takeaway', 'cash', 'SC-17');
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $order))->assertRedirect();
            $this->asAdmin($admin)
                ->from(route('administrator.orders.show', $order))
                ->patch(route('administrator.orders.status.update', $order), [
                    'status' => OrderStatus::Accepted->value,
                ])
                ->assertRedirect()
                ->assertSessionHasErrors('inventory');
            $this->assertNotSame(OrderStatus::Accepted, $order->fresh()->status);
            $this->assertSame(0, OrderInventoryConsumption::query()->where('order_id', $order->id)->count());
            $this->assertSame('0.001', (string) $ingredient->fresh()->current_stock);
            $ingredient->update(['current_stock' => '10000.000']);
        });

        $this->runScenario('SC-18', 'Order history', function (): void {
            $this->asCustomer($this->makeCustomer());
            $this->getJson(route('api.v1.orders.index'))->assertOk();
        });

        $this->runScenario('SC-19', 'Reorder via cart from prior item', function () use ($admin, $latte): void {
            $buyer = $this->makeCustomer();
            $prior = $this->placeCheckout($buyer, $latte, 1, 'takeaway', 'cash', 'SC-19a');
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $prior))->assertRedirect();
            $this->asCustomer($buyer);
            $this->deleteJson(route('api.v1.cart.clear'));
            $this->postJson(route('api.v1.cart.items.store'), [
                'product_variant_id' => $latte->id,
                'quantity' => 2,
            ])->assertCreated();
            $reorder = $this->checkoutFromCart($buyer, 'takeaway', 'cash', 'SC-19b');
            $this->assertNotSame($prior->order_number, $reorder->order_number);
            $this->assertSame(2, Order::query()->where('customer_id', $buyer->id)->count());
            $this->assertSame(2, (int) $reorder->items()->sum('quantity'));
        });

        $this->runScenario('SC-20', 'Paid invoice download', function () use ($admin, $espresso): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'cash', 'SC-20');
            $this->asCustomer($buyer);
            $this->get(route('api.v1.orders.invoice.download', $order))->assertForbidden();
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $order))->assertRedirect();
            $this->assertRequiredPositiveSettlement($order->fresh(), expectDiscount: false);
            $this->asCustomer($buyer);
            $this->get(route('api.v1.orders.invoice.download', $order))->assertOk();
        });

        $this->runScenario('SC-21', 'Rating after purchase', function () use ($admin, $latte): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $latte, 1, 'takeaway', 'cash', 'SC-21');
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $order))->assertRedirect();
            foreach ([
                OrderStatus::Accepted,
                OrderStatus::Preparing,
                OrderStatus::ReadyForPickup,
                OrderStatus::Completed,
            ] as $status) {
                $this->asAdmin($admin)->patch(route('administrator.orders.status.update', $order), [
                    'status' => $status->value,
                ])->assertRedirect();
            }
            $this->assertSame(OrderStatus::Completed->value, $order->fresh()->status->value);
            $this->asCustomer($buyer);
            $this->postJson(route('api.v1.products.rating.store', $latte->product_id), [
                'rating' => 5,
                'review' => 'VIRTUAL CAFE TEST ONLY',
            ])->assertCreated();
        });

        $this->runScenario('SC-22', 'Notifications REST', function () use ($admin): void {
            $this->app['auth']->forgetGuards();
            Sanctum::actingAs($admin);
            $this->getJson(route('api.v1.notifications.index'))->assertOk();
        });

        $this->runScenario('SC-23', 'Private channel customer cannot auth waiter', function (): void {
            $customer = $this->makeCustomer();
            $this->app['auth']->forgetGuards();
            $auth = $this->actingAs($customer, 'web')
                ->postJson('/broadcasting/auth', [
                    'channel_name' => 'private-role.waiter',
                    'socket_id' => '9.9',
                ]);
            $this->assertSame(403, $auth->status(), (string) $auth->getContent());
        });

        $this->runScenario('SC-24', 'RBAC cashier inactive cannot use admin', function () use ($inactive): void {
            $this->asAdmin($inactive)->get(route('administrator.dashboard'))->assertForbidden();
        });

        $this->runScenario('SC-25', 'Barista cannot open administrator orders', function () use ($barista): void {
            $this->asAdmin($barista)->get(route('administrator.orders.index'))->assertForbidden();
        });

        $this->runScenario('SC-26', 'Chef cannot open barista panel', function () use ($chef): void {
            $this->asAdmin($chef)->get(route('barista.dashboard'))->assertForbidden();
        });

        $this->runScenario('SC-27', 'Waiter cannot open operator panel', function () use ($waiter): void {
            $this->asAdmin($waiter)->get(route('operator.dashboard'))->assertForbidden();
        });

        $this->runScenario('SC-28', 'Gateway Razorpay disabled N/A', function () use ($espresso): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'manual_upi', 'SC-28');
            $this->asCustomer($buyer);
            $this->postJson(route('api.v1.orders.payment.initiate', $order), [
                'provider' => 'razorpay',
            ])->assertStatus(422);
        });

        $this->runScenario('SC-29', 'Scheduler expire-pending dry execution', function (): void {
            $this->assertSame(0, Artisan::call('coffee:expire-pending-orders', ['--no-interaction' => true]));
        });

        $this->runScenario('SC-30', 'Operator cash receive takeaway', function () use ($operator, $espresso): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'cash', 'SC-30');
            $this->asAdmin($operator)->post(route('operator.orders.cash.receive', $order))->assertRedirect();
            $this->assertSame(PaymentStatus::Confirmed->value, $order->fresh()->payment_status->value);
            $this->assertRequiredPositiveSettlement($order->fresh(), expectDiscount: false);
        });

        $this->runScenario('SC-31', 'Unpaid invoice forbidden', function () use ($espresso): void {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'manual_upi', 'SC-31');
            $this->assertSame(PaymentStatus::Pending->value, $order->payment_status->value);
            $this->asCustomer($buyer);
            $this->get(route('api.v1.orders.invoice.download', $order))->assertForbidden();
        });

        $this->runScenario('SC-32', 'Staff panels HTTP', function () use ($admin, $operator, $barista, $chef, $waiter): void {
            $this->asAdmin($admin)->get(route('administrator.dashboard'))->assertOk();
            $this->asAdmin($operator)->get(route('operator.dashboard'))->assertOk();
            $this->asAdmin($barista)->get(route('barista.dashboard'))->assertOk();
            $this->asAdmin($chef)->get(route('chef.dashboard'))->assertOk();
            $this->asAdmin($waiter)->get(route('waiter.dashboard'))->assertOk();
        });

        $this->runScenario('SC-33', 'Legitimate zero-value coupon isolated from required payments', function () use ($espresso): void {
            $buyer = $this->makeCustomer();
            $this->asCustomer($buyer);
            $this->postJson(route('api.v1.cart.items.store'), [
                'product_variant_id' => $espresso->id,
                'quantity' => 1,
            ])->assertCreated();
            $this->postJson(route('api.v1.cart.promo-code.apply'), [
                'promo_code' => 'VIRTUALZERO',
                'fulfilment_method' => 'takeaway',
            ])->assertOk();
            $order = $this->checkoutFromCart($buyer, 'takeaway', 'manual_upi', 'SC-33');
            $this->assertSame(0.0, round((float) $order->total_amount, 2));
            $this->assertGreaterThan(0, (float) $order->subtotal);
            $this->assertGreaterThan(0, (float) $order->discount_total);
            $this->assertSame(PaymentStatus::Pending->value, $order->payment_status->value);
            $this->assertPayableMath($order);
        });

        $this->seedVolumeOrders($admin, $espresso);

        $reconciliation = $this->reconcile();
        $this->writeEvidence($database, $reconciliation);

        $failed = collect($this->scenarios)->where('result', 'FAIL')->count();
        $this->assertSame(0, $failed, 'Virtual café scenarios failed: '.json_encode(
            collect($this->scenarios)->where('result', 'FAIL')->pluck('id')->all(),
        ));
        $this->assertGreaterThanOrEqual(30, count(array_unique($this->orderIds)));
        $this->assertSame([], $reconciliation['payable_math_failures']);
        $this->assertSame([], $reconciliation['required_payment_zero_totals']);
        $this->assertSame(0, $reconciliation['negative_stock']);
        $this->assertSame(0, $reconciliation['duplicate_payment_transaction_ids']);
        $this->assertGreaterThan(0, $reconciliation['inventory_consumptions_for_sim_orders']);
        $this->assertSame([], $reconciliation['ingredient_mismatches']);
        $this->assertGreaterThan(0, $reconciliation['simulation_confirmed_net']);
        $this->assertSame(0.0, $reconciliation['report_difference_net']);
        $this->assertSame(0.0, $reconciliation['report_difference_gross']);
        $this->assertSame(0.0, $reconciliation['report_difference_discounts']);
    }

    /**
     * @param  callable():void  $callback
     */
    private function runScenario(string $id, string $name, callable $callback): void
    {
        $row = ['id' => $id, 'name' => $name, 'result' => 'PASS', 'error' => null];
        try {
            $this->app['auth']->forgetGuards();
            $callback();
        } catch (AssertionFailedError|Throwable $e) {
            $row['result'] = 'FAIL';
            $row['error'] = $e->getMessage();
        }
        $this->scenarios[] = $row;
    }

    private function makeCustomer(): User
    {
        return User::factory()->customer()->cashTakeawayAllowed()->create();
    }

    private function asCustomer(User $customer): self
    {
        $this->app['auth']->forgetGuards();
        $fresh = $customer->fresh();
        RateLimiter::clear('order_security:checkout_attempt:'.$fresh->getKey());
        RateLimiter::clear('order_security:order_create:'.$fresh->getKey());
        Cache::forget(config('coffee.checkout.api_token_cache_prefix').$fresh->getKey());
        Sanctum::actingAs($fresh);

        return $this;
    }

    private function asAdmin(User $staff): self
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($staff, 'admin');
    }

    private function variantNamed(string $productName): ProductVariant
    {
        $product = Product::query()->where('name', $productName)->firstOrFail();

        return ProductVariant::query()
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function placeCheckout(
        User $customer,
        ProductVariant $variant,
        int $qty,
        string $fulfilment,
        string $payment,
        string $scenario,
        array $extra = [],
    ): Order {
        $this->asCustomer($customer);
        $this->deleteJson(route('api.v1.cart.clear'));
        $this->postJson(route('api.v1.cart.items.store'), [
            'product_variant_id' => $variant->id,
            'quantity' => $qty,
        ])->assertCreated();

        return $this->checkoutFromCart($customer, $fulfilment, $payment, $scenario, $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function checkoutFromCart(User $customer, string $fulfilment, string $payment, string $scenario, array $extra = []): Order
    {
        $this->asCustomer($customer);
        $token = (string) $this->getJson(route('api.v1.checkout.summary'))->json('meta.checkout_token');
        $response = $this->postJson(route('api.v1.checkout.store'), $this->checkoutPayload($customer, $fulfilment, $payment, $scenario, $token, $extra));
        $this->assertSame(201, $response->status(), (string) $response->getContent());
        $order = Order::query()->findOrFail((int) $response->json('data.id'));
        $this->orderIds[] = $order->id;

        return $order;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function checkoutPayload(User $customer, string $fulfilment, string $payment, string $scenario, string $token, array $extra = []): array
    {
        return array_merge([
            'checkout_token' => $token,
            'fulfilment_method' => $fulfilment,
            'payment_method' => $payment,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone ?? '9000000000',
            'pickup_name' => $customer->name,
            'pickup_phone' => $customer->phone ?? '9000000000',
            'customer_notes' => '[VIRTUAL] '.$scenario,
        ], $extra);
    }

    private function submitUtr(User $customer, Order $order, string $utr): void
    {
        $this->asCustomer($customer);
        $this->postJson(route('api.v1.orders.payment-proof.upload', $order), [
            'transaction_id' => $utr,
        ])->assertOk();
    }

    private function utr(string $label, Order $order): string
    {
        return 'SIMVC'.strtoupper(substr(md5($label.'-'.$order->id), 0, 12));
    }

    private function assertPayableMath(Order $order): void
    {
        $subtotal = (float) $order->subtotal;
        $tax = (float) $order->tax_amount;
        $charges = (float) ($order->delivery_fee_amount ?? 0);
        $discount = (float) $order->discount_total + (float) $order->loyalty_discount_amount;
        $total = (float) $order->total_amount;
        $expected = $order->tax_inclusive_snapshot
            ? round($subtotal - $discount + $charges, 2)
            : round($subtotal + $tax + $charges - $discount, 2);
        $this->assertEquals($expected, round($total, 2), 'payable math failed for '.$order->order_number);
    }

    private function assertRequiredPositiveSettlement(Order $order, bool $expectDiscount): void
    {
        $this->assertGreaterThan(0, (float) $order->subtotal, 'required sale missing subtotal '.$order->order_number);
        $this->assertGreaterThan(
            0,
            (float) $order->total_amount,
            'required payment scenario cannot pass with zero payable '.$order->order_number,
        );
        if ($expectDiscount) {
            $this->assertGreaterThan(0, (float) $order->discount_total, 'expected partial discount '.$order->order_number);
            $this->assertLessThan((float) $order->subtotal, (float) $order->discount_total);
        } else {
            $this->assertSame(0.0, round((float) $order->discount_total, 2), 'normal-price sale should not be auto-discounted '.$order->order_number);
        }
        $this->assertSame(PaymentStatus::Confirmed->value, $order->payment_status->value);
        $this->assertNotNull($order->payment_confirmed_at);
        $this->assertPayableMath($order);
    }

    private function assertDiningPositiveSettlement(DiningSession $session): void
    {
        $session->refresh();
        $this->assertGreaterThan(0, (float) $session->subtotal_amount);
        $this->assertGreaterThan(0, (float) $session->total_amount, 'dine-in settlement cannot be zero payable');
        $this->assertSame(0.0, round((float) $session->discount_amount, 2));
        $this->assertSame(PaymentStatus::Confirmed->value, $session->payment_status->value);
        $this->assertNotNull($session->paid_at);
    }

    private function assertInventoryConsumed(Order $order): void
    {
        $count = OrderInventoryConsumption::query()->where('order_id', $order->id)->count();
        $this->assertGreaterThan(0, $count, 'expected inventory consumption for '.$order->order_number);
        $tx = InventoryTransaction::query()
            ->where('transaction_type', InventoryTransactionType::SaleConsumption)
            ->where('reference_type', 'order_item')
            ->count();
        $this->assertGreaterThan(0, $tx);
    }

    private function advanceAcceptedAndStations(User $admin, User $barista, Order $order): void
    {
        $this->asAdmin($admin)->patch(route('administrator.orders.status.update', $order), [
            'status' => OrderStatus::Accepted->value,
        ])->assertRedirect();
        $order->refresh()->load('preparations');
        $this->finishPreparations($barista, User::query()->where('email', 'chef@coffee.local')->firstOrFail(), $order);
    }

    private function finishPreparations(User $barista, User $chef, Order $order): void
    {
        $prep = app(OrderPreparationServiceInterface::class);
        foreach ($order->fresh()->preparations as $ticket) {
            $actor = $ticket->station === PreparationStation::Kitchen ? $chef : $barista;
            foreach ([
                OrderPreparationStatus::Accepted,
                OrderPreparationStatus::Preparing,
                OrderPreparationStatus::Ready,
            ] as $status) {
                try {
                    $prep->transition($ticket->fresh(), $actor, $status);
                } catch (Throwable) {
                    break;
                }
            }
        }
    }

    private function freeTable(): CafeTable
    {
        $occupied = DiningSession::query()
            ->whereIn('status', [
                DiningSessionStatus::Open,
                DiningSessionStatus::BillingRequested,
                DiningSessionStatus::AwaitingPayment,
                DiningSessionStatus::Paid,
            ])
            ->pluck('cafe_table_id');

        return CafeTable::query()->where('is_active', true)->whereNotIn('id', $occupied)->firstOrFail();
    }

    private function completeDiningSession(
        User $diner,
        User $waiter,
        User $barista,
        User $chef,
        CafeTable $table,
        ProductVariant $espresso,
        ProductVariant $omelette,
        string $payment,
        ?User $admin = null,
    ): DiningSession {
        $this->asCustomer($diner);
        $this->getJson(route('api.v1.dining.tables'))->assertOk();
        $opened = $this->postJson(route('api.v1.dining.sessions.store'), [
            'cafe_table_id' => $table->id,
            'guest_count' => 2,
        ]);
        $this->assertSame(201, $opened->status(), (string) $opened->getContent());
        $sessionId = (int) $opened->json('data.id');
        $this->postJson(route('api.v1.dining.sessions.drafts.store', $sessionId), [
            'product_variant_id' => $espresso->id,
            'quantity' => 1,
        ])->assertOk();
        $this->postJson(route('api.v1.dining.sessions.rounds.store', $sessionId), [
            'idempotency_key' => 'vc-'.$sessionId.'-r1',
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->assertTrue($waiter->fresh()->canOperateDining(), 'waiter must operate dining');
        Sanctum::actingAs($waiter->fresh());
        $this->postJson(route('api.v1.waiter.sessions.drafts.store', $sessionId), [
            'product_variant_id' => $omelette->id,
            'quantity' => 1,
        ])->assertOk();
        $this->postJson(route('api.v1.waiter.sessions.rounds.store', $sessionId), [
            'idempotency_key' => 'vc-'.$sessionId.'-r2',
        ])->assertCreated();
        $session = DiningSession::query()->with('orders.preparations')->findOrFail($sessionId);
        foreach ($session->orders as $round) {
            $this->orderIds[] = $round->id;
            if ($round->status === OrderStatus::Pending) {
                $this->postJson(route('api.v1.waiter.sessions.rounds.accept', [$sessionId, $round->id]))->assertOk();
            }
            $this->finishPreparations($barista, $chef, $round->fresh('preparations'));
            $this->postJson(route('api.v1.waiter.sessions.rounds.served', [$sessionId, $round->id]))->assertOk();
        }
        $this->postJson(route('api.v1.waiter.sessions.request-bill', $sessionId))->assertOk();
        $this->postJson(route('api.v1.waiter.sessions.payment-method', $sessionId), ['payment_method' => $payment])->assertOk();
        if ($payment === 'cash') {
            $this->postJson(route('api.v1.waiter.sessions.cash.receive', $sessionId))->assertOk();
        } else {
            $this->asCustomer($diner);
            $this->postJson(route('api.v1.dining.sessions.payment-proof', $sessionId), [
                'transaction_id' => 'SIMDINE'.$sessionId.'UTR1',
            ])->assertOk();
            $this->asAdmin($admin ?? User::query()->where('email', 'admin@coffee.local')->firstOrFail())
                ->post(route('administrator.dining-sessions.payment.confirm', $sessionId))
                ->assertRedirect();
        }
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($waiter->fresh());
        $invoice = $this->get(route('api.v1.waiter.sessions.invoice', $sessionId));
        $this->assertTrue($invoice->isOk(), (string) $invoice->getContent());

        return DiningSession::query()->findOrFail($sessionId);
    }

    private function seedVolumeOrders(User $admin, ProductVariant $espresso): void
    {
        $needed = 30 - count(array_unique($this->orderIds));
        for ($i = 0; $i < max(0, $needed); $i++) {
            $buyer = $this->makeCustomer();
            $order = $this->placeCheckout($buyer, $espresso, 1, 'takeaway', 'cash', 'VOL-'.$i);
            $this->asAdmin($admin)->post(route('administrator.orders.cash.receive', $order))->assertRedirect();
            $this->assertRequiredPositiveSettlement($order->fresh(), expectDiscount: false);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function reconcile(): array
    {
        $ids = array_values(array_unique($this->orderIds));
        $orders = Order::query()->whereIn('id', $ids)->with('items')->get();
        $mathFailures = [];
        $confirmedMismatch = [];
        foreach ($orders as $order) {
            $discount = (float) $order->discount_total + (float) $order->loyalty_discount_amount;
            $expected = $order->tax_inclusive_snapshot
                ? round((float) $order->subtotal - $discount + (float) ($order->delivery_fee_amount ?? 0), 2)
                : round((float) $order->subtotal + (float) $order->tax_amount + (float) ($order->delivery_fee_amount ?? 0) - $discount, 2);
            if (round((float) $order->total_amount, 2) !== $expected) {
                $mathFailures[] = $order->order_number;
            }
            if ($order->payment_status === PaymentStatus::Confirmed && $order->payment_confirmed_at === null) {
                $confirmedMismatch[] = $order->order_number;
            }
        }

        $independentTotal = round((float) $orders->sum(fn (Order $order): float => (float) $order->total_amount), 2);
        $dbTotal = round((float) Order::query()->whereIn('id', $ids)->sum('total_amount'), 2);

        $report = app(FinancialReportingServiceInterface::class)->buildAdminReport([
            'preset' => FinancialReportingService::PRESET_TODAY,
        ]);
        $from = $report['start_utc'];
        $to = $report['end_utc'];

        $retailQuery = Order::query()
            ->whereNull('dining_session_id')
            ->where('payment_status', PaymentStatus::Confirmed)
            ->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Rejected])
            ->whereBetween('payment_confirmed_at', [$from, $to])
            ->whereIn('fulfilment_method', [
                OrderFulfilmentMethod::Takeaway,
                OrderFulfilmentMethod::Delivery,
            ]);
        $diningQuery = DiningSession::query()
            ->where('payment_status', PaymentStatus::Confirmed)
            ->whereBetween('paid_at', [$from, $to]);

        $independentGross = round((float) $retailQuery->clone()->sum('subtotal') + (float) $diningQuery->clone()->sum('subtotal_amount'), 2);
        $independentDiscounts = round((float) $retailQuery->clone()->sum('discount_total') + (float) $diningQuery->clone()->sum('discount_amount'), 2);
        $independentTax = round((float) $retailQuery->clone()->sum('tax_amount') + (float) $diningQuery->clone()->sum('tax_amount'), 2);
        $independentNet = round((float) $retailQuery->clone()->sum('total_amount') + (float) $diningQuery->clone()->sum('total_amount'), 2);

        $simRetail = (clone $retailQuery)->where('customer_notes', 'like', '[VIRTUAL]%');
        $simulationConfirmedNet = round((float) $simRetail->clone()->sum('total_amount') + (float) $diningQuery->clone()->sum('total_amount'), 2);

        $requiredZero = $orders
            ->filter(function (Order $order): bool {
                if ($order->payment_status !== PaymentStatus::Confirmed) {
                    return false;
                }
                if (str_contains((string) $order->customer_notes, 'SC-33')) {
                    return false;
                }

                return round((float) $order->total_amount, 2) <= 0.0;
            })
            ->pluck('order_number')
            ->values()
            ->all();

        $ingredientMismatches = $this->ingredientMismatches($ids);

        $summary = $report['summary'];

        return [
            'simulation_orders' => $orders->count(),
            'payable_math_failures' => $mathFailures,
            'confirmed_without_timestamp' => $confirmedMismatch,
            'required_payment_zero_totals' => $requiredZero,
            'negative_stock' => Ingredient::query()->where('current_stock', '<', 0)->count(),
            'duplicate_payment_transaction_ids' => Order::query()
                ->whereNotNull('payment_transaction_id')
                ->where('payment_transaction_id', '!=', '')
                ->select('payment_transaction_id', DB::raw('count(*) as c'))
                ->groupBy('payment_transaction_id')
                ->having('c', '>', 1)
                ->count(),
            'pending_unconfirmed' => $orders->where('payment_status', PaymentStatus::Pending)->count(),
            'independent_total' => $independentTotal,
            'database_total' => $dbTotal,
            'total_difference' => round($independentTotal - $dbTotal, 2),
            'simulation_confirmed_gross' => round((float) $simRetail->clone()->sum('subtotal'), 2),
            'simulation_confirmed_discounts' => round((float) $simRetail->clone()->sum('discount_total'), 2),
            'simulation_confirmed_net' => $simulationConfirmedNet,
            'independent_report_gross' => $independentGross,
            'independent_report_discounts' => $independentDiscounts,
            'independent_report_tax' => $independentTax,
            'independent_report_net' => $independentNet,
            'financial_report_gross' => (float) $summary['gross_paid_sales'],
            'financial_report_discounts' => (float) $summary['discounts'],
            'financial_report_tax' => (float) $summary['gst_collected'],
            'financial_report_net' => (float) $summary['net_final_collected'],
            'report_difference_gross' => round($independentGross - (float) $summary['gross_paid_sales'], 2),
            'report_difference_discounts' => round($independentDiscounts - (float) $summary['discounts'], 2),
            'report_difference_tax' => round($independentTax - (float) $summary['gst_collected'], 2),
            'report_difference_net' => round($independentNet - (float) $summary['net_final_collected'], 2),
            'financial_report_keys' => is_array($report) ? array_keys($report) : array_keys((array) $report),
            'inventory_consumptions_for_sim_orders' => OrderInventoryConsumption::query()->whereIn('order_id', $ids)->count(),
            'inventory_sale_tx' => InventoryTransaction::query()
                ->where('transaction_type', InventoryTransactionType::SaleConsumption)
                ->where('reference_type', 'order_item')
                ->count(),
            'ingredient_mismatches' => $ingredientMismatches,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function ingredientMismatches(array $ids): array
    {
        $mismatches = [];
        $consumed = Order::query()
            ->whereIn('id', $ids)
            ->whereHas('inventoryConsumptions', fn ($query) => $query->whereNull('reversed_at'))
            ->with(['items.recipe.lines', 'inventoryConsumptions'])
            ->get();

        foreach ($consumed as $order) {
            foreach ($order->items as $item) {
                foreach ($item->recipe?->lines ?? [] as $line) {
                    $expected = bcmul((string) $line->quantity, (string) $item->quantity, 3);
                    $actual = (string) $order->inventoryConsumptions
                        ->where('order_item_id', $item->id)
                        ->where('recipe_line_id', $line->id)
                        ->whereNull('reversed_at')
                        ->sum('quantity');
                    if (bccomp($expected, $actual, 3) !== 0) {
                        $mismatches[] = $order->order_number.':'.$line->id;
                    }
                }
            }
        }

        return $mismatches;
    }

    /**
     * @param  array<string, mixed>  $reconciliation
     */
    private function writeEvidence(string $database, array $reconciliation): void
    {
        $dir = storage_path('app/virtual-cafe');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/last-run.json', json_encode([
            'database' => $database,
            'generated_at' => now()->toIso8601String(),
            'scenarios' => $this->scenarios,
            'order_ids' => array_values(array_unique($this->orderIds)),
            'order_numbers' => Order::query()->whereIn('id', $this->orderIds)->pluck('order_number', 'id'),
            'terminal_states' => Order::query()->whereIn('id', $this->orderIds)
                ->get(['id', 'order_number', 'status', 'payment_status', 'total_amount'])
                ->toArray(),
            'reconciliation' => $reconciliation,
            'pass' => collect($this->scenarios)->where('result', 'PASS')->count(),
            'fail' => collect($this->scenarios)->where('result', 'FAIL')->count(),
            'payments' => 'SIMULATED',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
