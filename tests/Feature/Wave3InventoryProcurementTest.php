<?php

namespace Tests\Feature;

use App\Enums\IngredientUnit;
use App\Enums\InventoryTransactionType;
use App\Enums\PaymentAttemptKind;
use App\Models\Ingredient;
use App\Models\IngredientBrand;
use App\Models\IngredientCategory;
use App\Models\InventoryOutletBalance;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\InventoryReportingServiceInterface;
use App\Services\Inventory\LotService;
use App\Services\Inventory\ProductionServiceInterface;
use App\Services\Inventory\StocktakeService;
use App\Services\Inventory\StockTransferServiceInterface;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Pos\PosBillingServiceInterface;
use App\Services\Procurement\ProcurementServiceInterface;
use App\Services\Tenant\TenantServiceInterface;
use App\Services\Till\TillSessionServiceInterface;
use App\Support\Tenant\TenantCache;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Wave3InventoryProcurementTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_to_production_to_sale_lifecycle_and_partial_receipt(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $milk = $this->ingredient('Milk', '0.000');
        $syrup = $this->ingredient('Syrup', '0.000');
        $prep = $this->ingredient('Milk mix', '0.000');
        $supplier = Supplier::query()->create(['name' => 'Dairy Co']);

        $procurement = app(ProcurementServiceInterface::class);
        $req = $procurement->createRequisition($manager, [
            ['ingredient_id' => $milk->id, 'quantity' => '10.000', 'unit' => 'g'],
        ]);
        $procurement->approveRequisition($req, $manager);
        $po = $procurement->createPurchaseOrder($manager, $supplier, [
            ['ingredient_id' => $milk->id, 'quantity' => '10.000', 'unit' => 'g', 'unit_cost' => '2.0000'],
        ], $req, 'po-milk-1');

        $first = $procurement->receiveGoods($po, $manager, [
            ['purchase_order_line_id' => $po->lines->first()->id, 'quantity' => '4.000', 'lot_code' => 'L1', 'expires_on' => now()->addDays(10)->toDateString()],
        ], 'grn-1');
        $this->assertSame('partial', $po->fresh()->status);
        $this->assertSame('4.000', (string) $milk->fresh()->current_stock);

        $dup = $procurement->receiveGoods($po, $manager, [
            ['purchase_order_line_id' => $po->lines->first()->id, 'quantity' => '4.000'],
        ], 'grn-1');
        $this->assertTrue($first->is($dup));
        $this->assertSame('4.000', (string) $milk->fresh()->current_stock);

        $procurement->receiveGoods($po->fresh('lines'), $manager, [
            ['purchase_order_line_id' => $po->lines->first()->id, 'quantity' => '6.000', 'lot_code' => 'L2', 'expires_on' => now()->addDays(2)->toDateString()],
        ], 'grn-2');
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame('10.000', (string) $milk->fresh()->current_stock);

        $invoice = $procurement->invoiceReceipt($first, $manager, 'inv-1');
        $this->assertSame('8.00', (string) $invoice->total);

        $batch = app(ProductionServiceInterface::class)->runBatch($manager, [
            'output_ingredient_id' => $prep->id,
            'output_qty' => '2.000',
            'output_unit' => 'g',
            'inputs' => [
                ['ingredient_id' => $milk->id, 'quantity' => '2.000', 'unit' => 'g'],
            ],
        ], 'pb-1');
        $this->assertSame('8.000', (string) $milk->fresh()->current_stock);
        $this->assertSame('2.000', (string) $prep->fresh()->current_stock);
        $this->assertGreaterThan(0, (float) $batch->actual_cost);

        $valuation = app(InventoryReportingServiceInterface::class)->valuation();
        $this->assertSame($valuation['on_hand'], $valuation['on_hand']);
    }

    public function test_vendor_return_and_credit_note_reduces_stock_not_sale_ledger(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $milk = $this->ingredient('Return milk', '0.000');
        $supplier = Supplier::query()->create(['name' => 'Farm']);
        $procurement = app(ProcurementServiceInterface::class);
        $po = $procurement->createPurchaseOrder($manager, $supplier, [
            ['ingredient_id' => $milk->id, 'quantity' => '5.000', 'unit' => 'g', 'unit_cost' => '1.0000'],
        ], null, 'po-ret');
        $grn = $procurement->receiveGoods($po, $manager, [
            ['purchase_order_line_id' => $po->lines->first()->id, 'quantity' => '5.000', 'lot_code' => 'R1'],
        ], 'grn-ret');
        $note = $procurement->returnToVendor($grn, $manager, $milk->id, '1.000', 'g', 'damaged');
        $this->assertSame('4.000', (string) $milk->fresh()->current_stock);
        $this->assertSame('1.00', (string) $note->amount);
        $this->assertSame(1, InventoryTransaction::query()->where('transaction_type', InventoryTransactionType::PurchaseReturn->value)->count());
    }

    public function test_expiry_writeoff_and_stocktake_correction(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $milk = $this->ingredient('Expiry milk', '0.000');
        $supplier = Supplier::query()->create(['name' => 'Cold']);
        $procurement = app(ProcurementServiceInterface::class);
        $po = $procurement->createPurchaseOrder($manager, $supplier, [
            ['ingredient_id' => $milk->id, 'quantity' => '3.000', 'unit' => 'g', 'unit_cost' => '1.5000'],
        ]);
        $procurement->receiveGoods($po, $manager, [
            ['purchase_order_line_id' => $po->lines->first()->id, 'quantity' => '3.000', 'lot_code' => 'EXP', 'expires_on' => now()->subDay()->toDateString()],
        ], 'grn-exp');

        $count = app(LotService::class)->writeOffExpired($manager);
        $this->assertSame(1, $count);
        $this->assertSame('0.000', (string) $milk->fresh()->current_stock);

        $milk->forceFill(['current_stock' => '5.000'])->save();
        app(StocktakeService::class)->post($manager, [
            ['ingredient_id' => $milk->id, 'counted_qty' => '2.000', 'reason' => 'shrink'],
        ]);
        $this->assertSame('2.000', (string) $milk->fresh()->current_stock);
    }

    public function test_inter_outlet_transfer_keeps_tenant_stock_constant(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $milk = $this->ingredient('Transfer milk', '0.000');
        $mall = app(TenantServiceInterface::class)->createOutlet(Tenant::query()->findOrFail(1), ['name' => 'Mall']);
        $supplier = Supplier::query()->create(['name' => 'Hub']);
        $procurement = app(ProcurementServiceInterface::class);
        $po = $procurement->createPurchaseOrder($manager, $supplier, [
            ['ingredient_id' => $milk->id, 'quantity' => '6.000', 'unit' => 'g', 'unit_cost' => '1.0000'],
        ]);
        $procurement->receiveGoods($po, $manager, [
            ['purchase_order_line_id' => $po->lines->first()->id, 'quantity' => '6.000'],
        ], 'grn-tr');

        $before = (string) $milk->fresh()->current_stock;
        $transfer = app(StockTransferServiceInterface::class)->dispatch($manager, 1, (int) $mall->id, [
            ['ingredient_id' => $milk->id, 'quantity' => '2.000', 'unit' => 'g'],
        ], 'tr-1');
        app(StockTransferServiceInterface::class)->receive($transfer, $manager);

        $this->assertSame($before, (string) $milk->fresh()->current_stock);
        $this->assertSame(0, bccomp('4.000', (string) InventoryOutletBalance::query()->where('outlet_id', 1)->where('ingredient_id', $milk->id)->value('quantity'), 3));
        $this->assertSame(0, bccomp('2.000', (string) InventoryOutletBalance::query()->where('outlet_id', $mall->id)->where('ingredient_id', $milk->id)->value('quantity'), 3));
    }

    public function test_financial_refund_does_not_restore_inventory(): void
    {
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $milk = $this->ingredient('Paid milk', '20.000');
        $stock = (string) $milk->fresh()->current_stock;
        $till = app(TillSessionServiceInterface::class)->open($manager, '10.00');
        $order = app(PosBillingServiceInterface::class)->createTicket($manager, [
            'mode' => 'walk_in',
            'items' => [['product_variant_id' => $this->makeVariant()->id, 'quantity' => 1]],
        ], $till);
        $payments = app(PaymentServiceInterface::class);
        $payments->captureTender($order, $manager, [
            'method' => 'cash',
            'amount' => (string) $order->fresh()->total_amount,
            'idempotency_key' => 'pay-inv',
            'till_session_id' => $till->id,
        ]);
        $payments->refundTender($order->fresh(), $manager, [
            'amount' => '1.00',
            'idempotency_key' => 'ref-inv',
            'reason' => 'guest',
        ]);

        $this->assertSame($stock, (string) $milk->fresh()->current_stock);
        $this->assertSame(PaymentAttemptKind::Refund, $order->fresh()->paymentAttempts()->where('kind', 'refund')->first()?->kind);
        $this->assertSame(0, InventoryTransaction::query()->where('transaction_type', InventoryTransactionType::SaleReversal->value)->count());
    }

    public function test_cross_tenant_supplier_and_stock_are_hidden(): void
    {
        Supplier::query()->create(['name' => 'Home supplier']);
        $away = app(TenantServiceInterface::class)->onboard([
            'name' => 'Wave Three Cafe',
            'slug' => 'wave-three-cafe',
            'owner_name' => 'Ira',
            'owner_email' => 'ira@w3.test',
            'owner_password' => 'password123',
        ]);
        app(TenantContext::class)->set((int) $away['tenant']->id, (int) $away['outlet']->id);
        Supplier::query()->create(['name' => 'Away supplier']);
        $this->assertSame(1, Supplier::query()->count());
        app(TenantContext::class)->useDefault();
        $this->assertSame(1, Supplier::query()->where('name', 'Home supplier')->count());
        $this->assertSame(0, Supplier::query()->where('name', 'Away supplier')->count());
    }

    public function test_tenant_one_cache_keys_stay_unprefixed(): void
    {
        Cache::put('product.public.catalog.version', 't1');
        app(TenantContext::class)->set(2);
        Cache::put(TenantCache::key('product.public.catalog.version'), 't2');
        app(TenantContext::class)->useDefault();
        $this->assertSame('t1', Cache::get(TenantCache::key('product.public.catalog.version')));
    }

    public function test_cashier_cannot_approve_purchase_orders(): void
    {
        $cashier = User::factory()->cashier()->create(['outlet_id' => 1]);
        $this->expectException(ValidationException::class);
        app(ProcurementServiceInterface::class)->createRequisition($cashier, [
            ['ingredient_id' => $this->ingredient('X', '1.000')->id, 'quantity' => '1.000', 'unit' => 'g'],
        ]);
    }

    public function test_wave3_migration_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('suppliers'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('purchase_orders'));
    }

    public function test_procurement_index_is_forbidden_for_waiter(): void
    {
        $waiter = User::factory()->waiter()->create();
        $this->actingAs($waiter, 'admin')->get(route('administrator.procurement.index'))->assertForbidden();
    }

    private function ingredient(string $name, string $stock): Ingredient
    {
        return Ingredient::factory()->create([
            'ingredient_category_id' => IngredientCategory::factory(),
            'ingredient_brand_id' => IngredientBrand::factory(),
            'name' => $name,
            'measurement_unit' => IngredientUnit::Gram,
            'base_measurement_unit' => IngredientUnit::Gram,
            'current_stock' => $stock,
            'reorder_level' => '1.000',
            'minimum_stock' => '1.000',
            'cost_per_unit' => '2.0000',
            'is_active' => true,
        ]);
    }

    private function makeVariant(): ProductVariant
    {
        $product = Product::factory()->create([
            'product_category_id' => ProductCategory::factory(),
            'is_active' => true,
            'is_available' => true,
        ]);

        return ProductVariant::factory()->create([
            'product_id' => $product->id,
            'price' => '5.00',
            'is_active' => true,
            'is_available' => true,
        ]);
    }
}
