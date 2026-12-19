<?php

namespace Tests\Feature;

use App\Enums\DiningSessionStatus;
use App\Enums\OrderPreparationStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PreparationStation;
use App\Enums\ProductServingUnit;
use App\Enums\WebsiteSettingKey;
use App\Models\CafeTable;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\Dining\DiningSessionServiceInterface;
use App\Services\OrderPreparation\OrderPreparationServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReleaseCandidateDiningWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_starts_table_session_without_payment_qr_and_completes_two_station_rounds(): void
    {
        $this->enableDining();
        WebsiteSetting::query()->updateOrCreate(
            ['key' => WebsiteSettingKey::PaymentQrImagePath->value],
            [
                'section' => WebsiteSettingKey::PaymentQrImagePath->section(),
                'value_type' => WebsiteSettingKey::PaymentQrImagePath->valueType(),
                'value' => '',
            ],
        );

        $customer = User::factory()->customer()->create();
        $waiter = User::factory()->waiter()->create();
        $barista = User::factory()->barista()->create();
        $chef = User::factory()->chef()->create();
        $table = CafeTable::factory()->create(['code' => 'QR1', 'is_active' => true]);
        $bar = $this->makeVariant(PreparationStation::Bar, 'QR Latte');
        $kitchen = $this->makeVariant(PreparationStation::Kitchen, 'QR Toast');

        Sanctum::actingAs($customer);
        $tables = $this->getJson(route('api.v1.dining.tables'))->assertOk()->json('data');
        $this->assertNotEmpty(collect($tables)->firstWhere('code', 'QR1'));

        $sessionId = (int) $this->postJson(route('api.v1.dining.sessions.store'), [
            'cafe_table_id' => $table->id,
            'guest_count' => 2,
        ])->assertCreated()->json('data.id');

        $this->postJson(route('api.v1.dining.sessions.drafts.store', $sessionId), [
            'product_variant_id' => $bar->id,
            'quantity' => 1,
        ])->assertOk();
        $this->postJson(route('api.v1.dining.sessions.rounds.store', $sessionId), [
            'idempotency_key' => 'qr-round-1',
        ])->assertCreated();

        $dining = app(DiningSessionServiceInterface::class);
        $session = $dining->findActiveForTable($table);
        $this->assertNotNull($session);
        $round1 = $session->orders()->firstOrFail();
        $this->assertSame(OrderStatus::Pending, $round1->status);
        $round1 = $dining->acceptRound($session, $round1, $waiter);

        Sanctum::actingAs($waiter);
        $this->postJson(route('api.v1.waiter.sessions.drafts.store', $sessionId), [
            'product_variant_id' => $kitchen->id,
            'quantity' => 1,
        ])->assertOk();
        $this->postJson(route('api.v1.waiter.sessions.rounds.store', $sessionId), [
            'idempotency_key' => 'qr-round-2',
        ])->assertCreated();

        $session->refresh()->load('orders.preparations');
        $this->assertSame(2, $session->orders->count());

        $prep = app(OrderPreparationServiceInterface::class);
        foreach ($session->orders as $order) {
            foreach ($order->fresh('preparations')->preparations as $ticket) {
                $actor = $ticket->station === PreparationStation::Kitchen ? $chef : $barista;
                $prep->transition($ticket, $actor, OrderPreparationStatus::Accepted);
                $prep->transition($ticket->fresh(), $actor, OrderPreparationStatus::Preparing);
                $prep->transition($ticket->fresh(), $actor, OrderPreparationStatus::Ready);
            }
            $dining->markRoundServed($session->fresh(), $order->fresh(), $waiter);
        }

        $this->postJson(route('api.v1.waiter.sessions.request-bill', $sessionId))->assertOk();
        $this->postJson(route('api.v1.waiter.sessions.cash.receive', $sessionId))->assertOk();

        $session->refresh();
        $this->assertSame(PaymentStatus::Confirmed, $session->payment_status);
        $this->assertSame(DiningSessionStatus::Closed, $session->status);

        $this->get(route('api.v1.waiter.sessions.invoice', $sessionId))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    protected function makeVariant(PreparationStation $station, string $name): ProductVariant
    {
        $category = ProductCategory::factory()->create();
        $product = Product::factory()->create([
            'product_category_id' => $category->id,
            'name' => $name,
            'is_active' => true,
            'is_available' => true,
            'preparation_station' => $station,
        ]);

        return ProductVariant::factory()->withConsumableRecipe()->create([
            'product_id' => $product->id,
            'name' => 'Regular',
            'price' => '8.00',
            'is_active' => true,
            'is_available' => true,
            'serving_size_value' => '250.000',
            'serving_size_unit' => ProductServingUnit::Milliliter,
        ]);
    }

    protected function enableDining(): void
    {
        foreach ([
            [WebsiteSettingKey::FulfilmentDineInEnabled, '1'],
            [WebsiteSettingKey::OrderingManualClosed, '0'],
            [WebsiteSettingKey::TaxEnabled, '0'],
        ] as [$key, $value]) {
            WebsiteSetting::query()->updateOrCreate(
                ['key' => $key->value],
                [
                    'section' => $key->section(),
                    'value_type' => $key->valueType(),
                    'value' => $value,
                ],
            );
        }
    }
}
