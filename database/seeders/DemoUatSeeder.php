<?php

namespace Database\Seeders;

use App\Enums\CampaignStatus;
use App\Enums\IngredientUnit;
use App\Enums\PreparationStation;
use App\Enums\ProductServingUnit;
use App\Enums\ProductType;
use App\Enums\SupportChannel;
use App\Enums\UserRole;
use App\Models\CafeTable;
use App\Models\Campaign;
use App\Models\HrAttendance;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrPayrollPeriod;
use App\Models\Ingredient;
use App\Models\IngredientBrand;
use App\Models\IngredientCategory;
use App\Models\Outlet;
use App\Models\OutletMembership;
use App\Models\PlatformUser;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\Recipe;
use App\Models\RecipeLine;
use App\Models\Supplier;
use App\Models\SupportKbArticle;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\SettlementService;
use App\Services\Inventory\ProductionServiceInterface;
use App\Services\Payment\PaymentServiceInterface;
use App\Services\Pos\PosBillingServiceInterface;
use App\Services\Procurement\ProcurementServiceInterface;
use App\Services\Support\SupportTicketServiceInterface;
use App\Services\Tenant\TenantServiceInterface;
use App\Services\Till\TillSessionServiceInterface;
use App\Services\Workforce\PayrollService;
use App\Services\Workforce\WorkforceService;
use App\Support\Tenant\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class DemoUatSeeder extends Seeder
{
    public const PASSWORD = 'Demo-UAT-2026!';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->platformUsers();

        $harbour = Tenant::query()->withoutGlobalScopes()->findOrFail(1);
        $harbour->forceFill(['name' => 'Harbour Roastery'])->save();
        $tenants = app(TenantServiceInterface::class);
        $harbourMain = Outlet::query()->withoutGlobalScopes()->where('tenant_id', 1)->where('is_primary', true)->firstOrFail();
        $harbourOutlets = [$harbourMain];
        foreach ([['Indiranagar', 'indiranagar'], ['Airport', 'airport']] as [$name, $slug]) {
            $harbourOutlets[] = Outlet::query()->withoutGlobalScopes()
                ->where('tenant_id', 1)
                ->where('slug', $slug)
                ->first() ?? $tenants->createOutlet($harbour, ['name' => $name, 'slug' => $slug]);
        }

        $gardenExisting = Tenant::query()->withoutGlobalScopes()->where('slug', 'garden-bistro')->first();
        if ($gardenExisting === null) {
            $garden = $tenants->onboard([
                'name' => 'Garden Bistro',
                'slug' => 'garden-bistro',
                'outlet_name' => 'Main',
                'owner_name' => 'Garden Owner',
                'owner_email' => 'garden.owner@demo.test',
                'owner_password' => self::PASSWORD,
            ]);
            $gardenTenant = $garden['tenant'];
            $gardenMain = $garden['outlet'];
        } else {
            $gardenTenant = $gardenExisting;
            $gardenMain = Outlet::query()->withoutGlobalScopes()->where('tenant_id', $gardenTenant->id)->where('is_primary', true)->firstOrFail();
        }

        $gardenOutlets = [$gardenMain];
        foreach ([['Mall', 'mall'], ['Campus', 'campus']] as [$name, $slug]) {
            $gardenOutlets[] = Outlet::query()->withoutGlobalScopes()
                ->where('tenant_id', $gardenTenant->id)
                ->where('slug', $slug)
                ->first() ?? $tenants->createOutlet($gardenTenant, ['name' => $name, 'slug' => $slug]);
        }

        $this->populateTenant($harbour, $harbourOutlets, 'harbour', 9000000100);
        $this->populateTenant($gardenTenant, $gardenOutlets, 'garden', 9000000200);
    }

    /**
     * @param  list<Outlet>  $outlets
     */
    private function populateTenant(Tenant $tenant, array $outlets, string $key, int $phoneBase): void
    {
        $context = app(TenantContext::class);
        $primary = $outlets[0];
        $context->set((int) $tenant->id, (int) $primary->id);

        $owner = User::query()->updateOrCreate(
            ['email' => $key.'.owner@demo.test'],
            $this->user($tenant, $primary, UserRole::Owner, Str::title($key).' Owner', $phoneBase + 1),
        );
        $this->membership($owner, $primary);

        $roles = [
            UserRole::Manager,
            UserRole::Operator,
            UserRole::Cashier,
            UserRole::Barista,
            UserRole::Chef,
            UserRole::Waiter,
        ];
        $staff = [];
        foreach ($roles as $i => $role) {
            $emailRole = $role->value;
            $user = User::query()->updateOrCreate(
                ['email' => $key.'.'.$emailRole.'@demo.test'],
                $this->user($tenant, $primary, $role, Str::title($key).' '.$role->label(), $phoneBase + 10 + $i),
            );
            $this->membership($user, $primary);
            $staff[$emailRole] = $user;
        }

        User::query()->updateOrCreate(
            ['email' => $key.'.guest@demo.test'],
            $this->user($tenant, $primary, UserRole::Customer, Str::title($key).' Guest', $phoneBase + 90, true),
        );

        foreach (array_slice($outlets, 1) as $j => $outlet) {
            foreach ([UserRole::Cashier, UserRole::Waiter, UserRole::Chef] as $k => $role) {
                $user = User::query()->updateOrCreate(
                    ['email' => $key.'.'.$outlet->slug.'.'.$role->value.'@demo.test'],
                    $this->user($tenant, $outlet, $role, $outlet->name.' '.$role->label(), $phoneBase + 40 + ($j * 10) + $k),
                );
                $this->membership($user, $outlet);
            }
        }

        CafeTable::query()->updateOrCreate(
            ['code' => strtoupper($key).'-T1'],
            ['name' => 'Table 1', 'seats' => 2, 'is_active' => true, 'sort_order' => 1, 'outlet_id' => $primary->id],
        );

        $category = ProductCategory::query()->updateOrCreate(
            ['slug' => $key.'-espresso'],
            ['name' => 'Espresso', 'is_active' => true, 'sort_order' => 1],
        );
        $food = ProductCategory::query()->updateOrCreate(
            ['slug' => $key.'-kitchen'],
            ['name' => 'Kitchen', 'is_active' => true, 'sort_order' => 2],
        );

        $americano = $this->product($category, $key.'-americano', 'Americano', ProductType::Beverage, PreparationStation::Bar, '120.00');
        $sandwich = $this->product($food, $key.'-sandwich', 'Grilled sandwich', ProductType::Food, PreparationStation::Kitchen, '180.00');

        $ingCat = IngredientCategory::query()->updateOrCreate(['slug' => $key.'-dry'], ['name' => 'Dry goods']);
        $brand = IngredientBrand::query()->updateOrCreate(['slug' => $key.'-house'], ['name' => 'House']);
        $beans = $this->ingredient($ingCat, $brand, $key.'-beans', 'Coffee beans', '500.000');
        $bread = $this->ingredient($ingCat, $brand, $key.'-bread', 'Bread', '80.000');
        $mix = $this->ingredient($ingCat, $brand, $key.'-mix', 'Prep mix', '0.000');

        $this->recipe($americano, $beans, '18.000');
        $this->recipe($sandwich, $bread, '1.000');

        $supplier = Supplier::query()->updateOrCreate(['name' => Str::title($key).' Dairy Co']);
        $manager = $staff['manager'];
        $procurement = app(ProcurementServiceInterface::class);
        $po = $procurement->createPurchaseOrder($manager, $supplier, [
            ['ingredient_id' => $beans->id, 'quantity' => '200.000', 'unit' => 'g', 'unit_cost' => '1.5000'],
            ['ingredient_id' => $bread->id, 'quantity' => '40.000', 'unit' => 'g', 'unit_cost' => '0.8000'],
        ], null, $key.'-po-1');
        $grn = $procurement->receiveGoods($po->fresh('lines'), $manager, [
            ['purchase_order_line_id' => $po->lines[0]->id, 'quantity' => '200.000', 'lot_code' => strtoupper($key).'B1'],
            ['purchase_order_line_id' => $po->lines[1]->id, 'quantity' => '40.000', 'lot_code' => strtoupper($key).'R1'],
        ], $key.'-grn-1');
        $procurement->invoiceReceipt($grn, $manager, $key.'-inv-1');

        app(ProductionServiceInterface::class)->runBatch($manager, [
            'output_ingredient_id' => $mix->id,
            'output_qty' => '10.000',
            'output_unit' => 'g',
            'inputs' => [['ingredient_id' => $beans->id, 'quantity' => '10.000', 'unit' => 'g']],
        ], $key.'-pb-1');

        $cashier = $staff['cashier'];
        $tills = app(TillSessionServiceInterface::class);
        $pos = app(PosBillingServiceInterface::class);
        $payments = app(PaymentServiceInterface::class);
        $till = $tills->currentOpen() ?? $tills->open($cashier, '200.00');

        foreach ([0, 1, 2] as $day) {
            Carbon::setTestNow(now()->subDays($day)->setTime(11, 15));
            $order = $pos->createTicket($cashier, [
                'mode' => 'walk_in',
                'items' => [
                    ['product_variant_id' => $americano->id, 'quantity' => 1],
                    ['product_variant_id' => $sandwich->id, 'quantity' => 1],
                ],
            ], $till);
            $payments->captureTender($order, $cashier, [
                'method' => 'cash',
                'amount' => (string) $order->fresh()->total_amount,
                'idempotency_key' => $key.'-sale-'.$day,
                'till_session_id' => $till->id,
            ]);
        }
        Carbon::setTestNow();

        $attempt = $order->fresh()->paymentAttempts()->first();
        if ($attempt !== null) {
            app(SettlementService::class)->reconcile('cash_simulated', $key.'-batch-1', (string) $attempt->amount, [
                ['reference_type' => 'payment_attempt', 'reference_id' => (int) $attempt->id, 'amount' => (string) $attempt->amount],
            ]);
        }

        $hr = app(WorkforceService::class);
        $dept = HrDepartment::query()->firstOrCreate(
            ['name' => 'Bar', 'outlet_id' => $primary->id],
        );
        $employee = HrEmployee::query()->where('user_id', $staff['barista']->id)->first()
            ?? $hr->enroll($staff['barista'], $dept, '120.00', '2.00');
        if (! HrAttendance::query()->where('hr_employee_id', $employee->id)->where('status', 'closed')->exists()) {
            Carbon::setTestNow('2026-12-18 09:00:00');
            $shift = $hr->schedule($employee, now(), now()->addHours(8));
            $punch = $hr->clockIn($employee, $shift);
            Carbon::setTestNow(now()->addHours(8));
            $hr->clockOut($punch->fresh());
            Carbon::setTestNow();
        }
        $pay = app(PayrollService::class);
        $period = HrPayrollPeriod::query()->firstOrCreate(
            ['starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'],
            ['status' => 'open'],
        );
        $slip = $pay->draftPayslip($period, $employee->fresh());
        if ($slip->status !== 'approved') {
            $pay->approve($slip, $manager);
        }

        if (! Campaign::query()->where('name', Str::title($key).' loyalty push')->exists()) {
            Campaign::factory()->create([
                'name' => Str::title($key).' loyalty push',
                'status' => CampaignStatus::Active,
                'title' => 'Earn points on espresso',
                'message' => 'UAT simulated campaign. Not a live send.',
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonth(),
            ]);
        }

        SupportKbArticle::query()->updateOrCreate(
            ['slug' => $key.'-billing-faq'],
            [
                'tenant_id' => $tenant->id,
                'audience' => 'merchant',
                'title' => 'How cash tenders work',
                'body' => 'Record cash on the cashier till. Gateways stay simulated in UAT.',
                'is_published' => true,
            ],
        );

        $subject = Str::title($key).' printer offline (simulated)';
        if (! SupportTicket::query()->where('subject', $subject)->exists()) {
            app(SupportTicketServiceInterface::class)->create([
                'channel' => SupportChannel::Merchant->value,
                'severity' => 's3',
                'subject' => $subject,
                'body' => 'UAT ticket. No hardware dispatch.',
                'tenant_id' => $tenant->id,
                'outlet_id' => $primary->id,
            ], $owner);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function user(Tenant $tenant, Outlet $outlet, UserRole $role, string $name, int $phone, bool $customer = false): array
    {
        return [
            'tenant_id' => $tenant->id,
            'outlet_id' => $outlet->id,
            'name' => $name,
            'phone' => (string) $phone,
            'role' => $role,
            'is_active' => true,
            'password' => self::PASSWORD,
            'email_verified_at' => now(),
            'cash_takeaway_allowed' => $customer,
        ];
    }

    private function membership(User $user, Outlet $outlet): void
    {
        OutletMembership::query()->updateOrCreate(
            ['user_id' => $user->id, 'outlet_id' => $outlet->id],
            ['is_primary' => true],
        );
    }

    private function product(ProductCategory $category, string $slug, string $name, ProductType $type, PreparationStation $station, string $price): ProductVariant
    {
        $product = Product::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'product_category_id' => $category->id,
                'name' => $name,
                'is_active' => true,
                'is_available' => true,
                'product_type' => $type,
                'preparation_station' => $station,
            ],
        );

        return ProductVariant::query()->updateOrCreate(
            ['product_id' => $product->id, 'name' => 'Regular'],
            [
                'serving_size_value' => '300.000',
                'serving_size_unit' => ProductServingUnit::Milliliter,
                'price' => $price,
                'is_active' => true,
                'is_available' => true,
            ],
        );
    }

    private function ingredient(IngredientCategory $category, IngredientBrand $brand, string $slug, string $name, string $stock): Ingredient
    {
        return Ingredient::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'ingredient_category_id' => $category->id,
                'ingredient_brand_id' => $brand->id,
                'name' => $name,
                'measurement_unit' => IngredientUnit::Gram,
                'base_measurement_unit' => IngredientUnit::Gram,
                'purchase_quantity' => '100.000',
                'purchase_quantity_base' => '100.000',
                'purchase_cost' => '125.00',
                'current_stock' => $stock,
                'reorder_level' => '20.000',
                'minimum_stock' => '10.000',
                'cost_per_unit' => '1.2500',
                'is_active' => true,
            ],
        );
    }

    private function recipe(ProductVariant $variant, Ingredient $ingredient, string $qty): void
    {
        $recipe = Recipe::query()->updateOrCreate(
            ['product_variant_id' => $variant->id, 'version' => 1],
            ['is_active' => true, 'preparation_notes' => 'UAT recipe'],
        );
        RecipeLine::query()->updateOrCreate(
            ['recipe_id' => $recipe->id, 'ingredient_id' => $ingredient->id],
            [
                'quantity' => $qty,
                'measurement_unit' => IngredientUnit::Gram,
                'base_quantity' => $qty,
                'base_measurement_unit' => IngredientUnit::Gram,
                'sort_order' => 1,
                'show_to_customer' => true,
                'customer_label' => $ingredient->name,
            ],
        );
    }

    private function platformUsers(): void
    {
        PlatformUser::query()->updateOrCreate(
            ['email' => 'platform.admin@demo.test'],
            [
                'name' => 'Platform Admin',
                'role' => 'admin',
                'is_active' => true,
                'password' => self::PASSWORD,
                'email_verified_at' => now(),
            ],
        );
        PlatformUser::query()->updateOrCreate(
            ['email' => 'platform.agent@demo.test'],
            [
                'name' => 'Platform Agent',
                'role' => 'agent',
                'is_active' => true,
                'password' => self::PASSWORD,
                'email_verified_at' => now(),
            ],
        );
    }
}
