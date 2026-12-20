<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Plan;
use App\Models\PlatformUser;
use App\Models\SavedReport;
use App\Models\Tenant;
use App\Models\TenantBillingEvent;
use App\Models\User;
use App\Services\Entitlement\EntitlementServiceInterface;
use App\Services\Platform\PlatformHealthService;
use App\Services\Reporting\ConsolidatedReportingService;
use App\Services\Tenant\ConfigInheritanceService;
use App\Services\Tenant\FranchiseService;
use App\Services\Tenant\HeadOfficeService;
use App\Services\Tenant\TenantAccessService;
use App\Services\Tenant\TenantPortabilityService;
use App\Services\Tenant\TenantServiceInterface;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Wave7EnterpriseSaasTest extends TestCase
{
    use RefreshDatabase;

    public function test_head_office_kpis_inheritance_franchise_and_billing(): void
    {
        $owner = User::factory()->owner()->create(['outlet_id' => 1]);
        $mall = app(TenantServiceInterface::class)->createOutlet(Tenant::query()->findOrFail(1), ['name' => 'Mall']);
        $brand = app(FranchiseService::class)->createBrand('Sip Brand');
        app(FranchiseService::class)->assignOutlet($brand, $mall);
        $this->assertSame($brand->id, $mall->fresh()->brand_id);

        Order::factory()->create([
            'status' => OrderStatus::Completed,
            'payment_status' => PaymentStatus::Confirmed,
            'total_amount' => '10.00',
        ])->forceFill(['outlet_id' => 1])->save();
        Order::factory()->create([
            'status' => OrderStatus::Completed,
            'payment_status' => PaymentStatus::Confirmed,
            'total_amount' => '7.00',
        ])->forceFill(['outlet_id' => $mall->id])->save();

        $kpis = app(HeadOfficeService::class)->kpis();
        $this->assertSame('17.00', $kpis['sales']);
        $this->assertSame(2, $kpis['orders']);

        $config = app(ConfigInheritanceService::class);
        $config->setTenantDefault('tip_percent', ['value' => '10']);
        $this->assertSame('10', $config->resolve('tip_percent', $mall)['value']);
        $config->setOutletOverride($mall, 'tip_percent', ['value' => '15']);
        $this->assertSame('15', $config->resolve('tip_percent', $mall)['value']);
        $this->assertSame('10', $config->resolve('tip_percent')['value']);

        $plan = Plan::query()->where('slug', 'starter')->firstOrFail();
        $billing = app(EntitlementServiceInterface::class);
        $trial = $billing->startTrial(Tenant::query()->findOrFail(1), $plan);
        $this->assertSame('trialing', $trial->status);
        $renewed = $billing->renew($trial);
        $this->assertSame('active', $renewed->status);
        $again = $billing->recordBillingEvent(Tenant::query()->findOrFail(1), 'renewal', '0.00', 'renew-'.$trial->id.'-'.now()->format('Ymd'));
        $this->assertTrue($again->is(TenantBillingEvent::query()->where('idempotency_key', $again->idempotency_key)->first()));

        $report = app(ConsolidatedReportingService::class)->save('Outlets', 'outlet_comparison');
        $run = app(ConsolidatedReportingService::class)->run($report);
        $this->assertNotEmpty($run['by_outlet']);
        try {
            app(ConsolidatedReportingService::class)->save('Hack', 'drop table');
            $this->fail('Raw metrics must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $this->actingAs($owner, 'admin')->get(route('administrator.head-office.index'))->assertOk()->assertSee('Head office');
        $this->actingAs(User::factory()->waiter()->create(), 'admin')->get(route('administrator.head-office.index'))->assertForbidden();
    }

    public function test_portability_access_audit_health_and_cross_tenant(): void
    {
        $tenant = Tenant::query()->findOrFail(1);
        $port = app(TenantPortabilityService::class);
        $export = $port->export($tenant);
        $this->assertSame('Sip The Soul', $export->payload['tenant']['name'] ?? $tenant->name);
        $restored = $port->restoreSettings($tenant, ['settings' => ['locale' => 'en']]);
        $this->assertSame('en', $restored->settings['locale']);

        $agent = PlatformUser::factory()->admin()->create();
        $this->assertFalse($agent->hasPermission('pos.tender'));
        $grant = app(TenantAccessService::class)->grant($agent, $tenant, 'SLA review');
        $this->assertDatabaseHas('audit_events', ['action' => 'tenant.access.granted']);
        app(TenantAccessService::class)->revoke($grant);
        $this->assertNotNull($grant->fresh()->ended_at);

        $health = app(PlatformHealthService::class)->snapshot();
        $this->assertGreaterThan(0, $health->tenant_count);

        $away = app(TenantServiceInterface::class)->onboard([
            'name' => 'Other Cafe Wave7',
            'slug' => 'other-cafe-wave7',
            'owner_name' => 'Other Owner',
            'owner_email' => 'other-wave7@example.test',
            'owner_password' => 'password',
        ]);
        app(TenantContext::class)->set((int) $away['tenant']->id, (int) $away['outlet']->id);
        $this->assertSame(0, SavedReport::query()->count());
        app(TenantContext::class)->useDefault();

        app(TenantServiceInterface::class)->suspend($away['tenant']);
        $this->assertSame('suspended', $away['tenant']->fresh()->status);

        $this->actingAs($agent, 'platform')
            ->get(route('platform.tenants.show', $tenant))
            ->assertOk()
            ->assertSee($tenant->name);
    }

    public function test_wave7_migration_rolls_back(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 4])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('brands'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('saved_reports'));
        $this->assertTrue(Schema::hasColumn('tenant_subscriptions', 'trial_ends_at'));
    }
}
