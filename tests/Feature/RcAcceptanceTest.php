<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductServingUnit;
use App\Models\HrEmployee;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Pos\PosBillingServiceInterface;
use App\Services\Tenant\TenantServiceInterface;
use App\Services\Till\TillSessionServiceInterface;
use App\Services\Workforce\PayrollService;
use App\Services\Workforce\WorkforceService;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RcAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_to_ledger_payroll_and_cross_tenant(): void
    {
        Carbon::setTestNow('2026-04-01 10:00:00');
        $cashier = User::factory()->cashier()->create(['outlet_id' => 1]);
        $manager = User::factory()->manager()->create(['outlet_id' => 1]);
        $category = ProductCategory::factory()->create();
        $product = Product::factory()->create([
            'product_category_id' => $category->id,
            'is_active' => true,
            'is_available' => true,
        ]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'name' => 'Regular',
            'serving_size_value' => '300.000',
            'serving_size_unit' => ProductServingUnit::Milliliter,
            'price' => '10.00',
            'is_active' => true,
            'is_available' => true,
        ]);
        $till = app(TillSessionServiceInterface::class)->open($cashier, '50.00');
        $order = app(PosBillingServiceInterface::class)->createTicket($cashier, [
            'mode' => 'walk_in',
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ], $till);
        app(PaymentServiceInterface::class)->captureTender($order, $cashier, [
            'method' => 'cash',
            'amount' => (string) $order->fresh()->total_amount,
            'idempotency_key' => 'rc-tender-1',
            'till_session_id' => $till->id,
        ]);
        $this->assertSame(PaymentStatus::Confirmed, $order->fresh()->payment_status);

        $hr = app(WorkforceService::class);
        $dept = $hr->createDepartment('Bar');
        $employee = $hr->enroll($manager, $dept, '10.00', '2.00');
        $shift = $hr->schedule($employee, now(), now()->addHours(8));
        $punch = $hr->clockIn($employee, $shift);
        Carbon::setTestNow(now()->addHours(8));
        $hr->clockOut($punch->fresh());
        $pay = app(PayrollService::class);
        $period = $pay->openPeriod('2026-04-01', '2026-04-30');
        $slip = $pay->draftPayslip($period, $employee->fresh());
        $pay->approve($slip, $manager);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', $slip->idempotency_key)->count());

        $away = app(TenantServiceInterface::class)->onboard([
            'name' => 'RC Other',
            'slug' => 'rc-other',
            'owner_name' => 'Other',
            'owner_email' => 'rc-other@example.test',
            'owner_password' => 'password',
        ]);
        app(TenantContext::class)->set((int) $away['tenant']->id, (int) $away['outlet']->id);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, HrEmployee::query()->count());
        app(TenantContext::class)->useDefault();
        $this->assertGreaterThan(0, Order::query()->where('status', OrderStatus::Completed->value)->orWhere('payment_status', PaymentStatus::Confirmed)->count());
    }
}
