<?php

namespace Tests\Feature;

use App\Enums\SupportChannel;
use App\Enums\SupportMessageVisibility;
use App\Enums\SupportTicketStatus;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\PlatformUser;
use App\Models\Product;
use App\Models\SupportKbArticle;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\SupportTicketServiceInterface;
use App\Services\Tenant\TenantServiceInterface;
use App\Support\Tenant\TenantCache;
use App\Support\Tenant\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Wave1TenancyIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase1_cafe_is_backfilled_as_tenant_one(): void
    {
        $this->assertDatabaseHas('tenants', ['id' => 1, 'slug' => 'sip-the-soul']);
        $this->assertDatabaseHas('outlets', ['id' => 1, 'tenant_id' => 1, 'slug' => 'main']);

        $user = User::factory()->customer()->create();
        $this->assertSame(1, (int) $user->tenant_id);
        $this->assertTrue(Schema::hasColumn('orders', 'tenant_id'));
    }

    public function test_second_tenant_products_are_not_visible_on_default_catalog(): void
    {
        $tenantTwo = $this->provisionSecondTenant();
        app(TenantContext::class)->set((int) $tenantTwo['tenant']->id, (int) $tenantTwo['outlet']->id);
        Product::factory()->create(['name' => 'Tenant Two Latte']);

        app(TenantContext::class)->useDefault();
        $this->assertNull(Product::query()->where('name', 'Tenant Two Latte')->first());

        $this->getJson(route('api.v1.catalog.products.index'))
            ->assertOk()
            ->assertJsonMissing(['name' => 'Tenant Two Latte']);
    }

    public function test_tenant_header_isolates_catalog_cache_keys(): void
    {
        Cache::put('product.public.catalog.version', 'default-tenant');
        app(TenantContext::class)->set(2);
        Cache::put(TenantCache::key('product.public.catalog.version'), 'other-tenant');

        app(TenantContext::class)->useDefault();
        $this->assertSame('default-tenant', Cache::get(TenantCache::key('product.public.catalog.version')));

        app(TenantContext::class)->set(2);
        $this->assertSame('other-tenant', Cache::get(TenantCache::key('product.public.catalog.version')));
    }

    public function test_cross_tenant_support_ticket_is_not_found(): void
    {
        $tenantTwo = $this->provisionSecondTenant();
        $homeCustomer = User::factory()->customer()->create();
        $awayCustomer = $tenantTwo['owner'];

        app(TenantContext::class)->set((int) $tenantTwo['tenant']->id, (int) $tenantTwo['outlet']->id);
        $awayTicket = app(SupportTicketServiceInterface::class)->create([
            'channel' => SupportChannel::Customer->value,
            'subject' => 'Away order issue',
            'body' => 'Missing pastry',
            'tenant_id' => $tenantTwo['tenant']->id,
        ], $awayCustomer);

        app(TenantContext::class)->useDefault();
        Sanctum::actingAs($homeCustomer);

        $this->getJson(route('api.v1.support.tickets.show', $awayTicket))
            ->assertNotFound();
    }

    public function test_customer_cannot_read_private_notes(): void
    {
        $customer = User::factory()->customer()->create();
        $manager = User::factory()->manager()->create();
        $service = app(SupportTicketServiceInterface::class);

        $ticket = $service->create([
            'channel' => SupportChannel::Customer->value,
            'subject' => 'Payment stuck',
            'body' => 'UTR submitted',
        ], $customer);

        $service->reply($ticket, 'Internal UTR check', $manager, true);

        Sanctum::actingAs($customer);
        $this->getJson(route('api.v1.support.tickets.show', $ticket))
            ->assertOk()
            ->assertJsonMissing(['body' => 'Internal UTR check'])
            ->assertJsonFragment(['body' => 'UTR submitted']);
    }

    public function test_platform_agent_cannot_use_cafe_administrator_panel(): void
    {
        $agent = PlatformUser::factory()->create();

        $adminResponse = $this->actingAs($agent, 'platform')->get(route('administrator.dashboard'));
        $this->assertTrue(in_array($adminResponse->status(), [302, 403], true), 'platform agent reached cafe admin');

        app(TenantContext::class)->useDefault();
        auth('platform')->forgetUser();
        $owner = User::factory()->owner()->create();
        $platformResponse = $this->actingAs($owner, 'admin')->get(route('platform.dashboard'));
        $this->assertTrue(in_array($platformResponse->status(), [302, 403], true), 'cafe owner reached platform');
    }

    public function test_platform_onboards_tenant_with_multiple_outlets(): void
    {
        $agent = PlatformUser::factory()->admin()->create();

        $this->actingAs($agent, 'platform')
            ->post(route('platform.tenants.store'), [
                'name' => 'Second Soul',
                'owner_name' => 'Priya',
                'owner_email' => 'priya@secondsoul.test',
                'owner_password' => 'password123',
            ])
            ->assertRedirect(route('platform.tenants.index'));

        $tenant = Tenant::query()->withoutGlobalScopes()->where('slug', 'second-soul')->firstOrFail();
        $this->assertSame(1, Outlet::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());

        app(TenantContext::class)->set((int) $tenant->id);
        $second = app(TenantServiceInterface::class)->createOutlet($tenant, ['name' => 'Airport']);
        $this->assertSame($tenant->id, $second->tenant_id);
        $this->assertSame(2, Outlet::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_merchant_tickets_are_visible_to_platform_not_other_tenants(): void
    {
        $tenantTwo = $this->provisionSecondTenant();
        app(TenantContext::class)->set((int) $tenantTwo['tenant']->id, (int) $tenantTwo['outlet']->id);
        $ticket = app(SupportTicketServiceInterface::class)->create([
            'channel' => SupportChannel::Merchant->value,
            'subject' => 'POS printer',
            'body' => 'Offline',
            'tenant_id' => $tenantTwo['tenant']->id,
        ], $tenantTwo['owner']);

        $agent = PlatformUser::factory()->create();
        $this->actingAs($agent, 'platform')
            ->get(route('platform.support.show', $ticket->id))
            ->assertOk()
            ->assertSee('POS printer');

        app(TenantContext::class)->useDefault();
        $otherOwner = User::factory()->owner()->create();
        $this->actingAs($otherOwner, 'admin')
            ->get(route('administrator.support.show', $ticket))
            ->assertNotFound();
    }

    public function test_help_articles_are_published_for_customers(): void
    {
        SupportKbArticle::query()->create([
            'tenant_id' => null,
            'audience' => 'customer',
            'slug' => 'refunds',
            'title' => 'Refunds',
            'body' => 'Staff process refunds.',
            'is_published' => true,
        ]);

        $customer = User::factory()->customer()->create();
        Sanctum::actingAs($customer);
        $this->getJson(route('api.v1.support.articles.index'))
            ->assertOk()
            ->assertJsonFragment(['slug' => 'refunds']);
    }

    public function test_wave1_migration_rolls_back_and_reapplies(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 10])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('tenants'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('tenants'));
        $this->assertDatabaseHas('tenants', ['id' => 1]);
    }

    public function test_owner_cannot_view_foreign_tenant_order(): void
    {
        $homeOwner = User::factory()->owner()->create();
        $away = $this->provisionSecondTenant();

        app(TenantContext::class)->set((int) $away['tenant']->id, (int) $away['outlet']->id);
        $order = Order::factory()->create([
            'customer_id' => $away['owner']->id,
            'tenant_id' => $away['tenant']->id,
            'outlet_id' => $away['outlet']->id,
        ]);

        app(TenantContext::class)->useDefault();
        $this->assertFalse($homeOwner->can('view', $order));
        $this->assertTrue($away['owner']->can('view', $order));
    }

    public function test_waiter_cannot_open_tenant_admin_settings(): void
    {
        $waiter = User::factory()->waiter()->create();

        $this->actingAs($waiter, 'admin')
            ->get(route('administrator.tenant.edit'))
            ->assertForbidden();
    }

    public function test_sla_escalates_open_ticket_after_due_time(): void
    {
        $customer = User::factory()->customer()->create();
        $ticket = app(SupportTicketServiceInterface::class)->create([
            'channel' => SupportChannel::Customer->value,
            'severity' => 's4',
            'subject' => 'Slow',
            'body' => 'Waiting',
        ], $customer);

        $ticket->forceFill(['first_response_due_at' => now()->subMinute()])->save();
        app(SupportTicketServiceInterface::class)->escalateIfDue($ticket->fresh());

        $this->assertSame(SupportTicketStatus::Escalated, $ticket->fresh()->status);
        $this->assertSame(SupportMessageVisibility::Public, $ticket->messages()->first()->visibility);
    }

    /**
     * @return array{tenant: Tenant, outlet: Outlet, owner: User}
     */
    private function provisionSecondTenant(): array
    {
        $result = app(TenantServiceInterface::class)->onboard([
            'name' => 'Other Cafe',
            'slug' => 'other-cafe',
            'owner_name' => 'Asha',
            'owner_email' => 'asha@othercafe.test',
            'owner_password' => 'password123',
        ]);

        app(TenantContext::class)->useDefault();

        return $result;
    }
}
