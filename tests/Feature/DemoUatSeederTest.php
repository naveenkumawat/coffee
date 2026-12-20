<?php

namespace Tests\Feature;

use App\Models\HrPayslip;
use App\Models\Outlet;
use App\Models\PlatformUser;
use App\Models\PurchaseOrder;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DemoUatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoUatSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_uat_seed_creates_two_tenants_three_outlets_and_roles(): void
    {
        $this->seed(DemoUatSeeder::class);

        $this->assertSame(2, Tenant::query()->withoutGlobalScopes()->count());
        $this->assertSame(3, Outlet::query()->withoutGlobalScopes()->where('tenant_id', 1)->count());
        $garden = Tenant::query()->withoutGlobalScopes()->where('slug', 'garden-bistro')->first();
        $this->assertNotNull($garden);
        $this->assertSame(3, Outlet::query()->withoutGlobalScopes()->where('tenant_id', $garden->id)->count());

        foreach (['harbour.owner@demo.test', 'harbour.cashier@demo.test', 'harbour.waiter@demo.test', 'harbour.chef@demo.test', 'harbour.guest@demo.test', 'garden.owner@demo.test'] as $email) {
            $this->assertTrue(User::query()->withoutGlobalScopes()->where('email', $email)->exists(), $email);
        }
        $this->assertTrue(PlatformUser::query()->where('email', 'platform.admin@demo.test')->exists());
        $this->assertGreaterThan(0, PurchaseOrder::query()->withoutGlobalScopes()->count());
        $this->assertGreaterThan(0, SupportTicket::query()->withoutGlobalScopes()->count());
        $this->assertGreaterThan(0, HrPayslip::query()->withoutGlobalScopes()->where('status', 'approved')->count());

        $this->post(route('administrator.login.store'), [
            'email' => 'garden.owner@demo.test',
            'password' => DemoUatSeeder::PASSWORD,
        ])->assertRedirect(route('administrator.dashboard'));
    }

    public function test_live_coffee_database_is_refused(): void
    {
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'coffee');

        $this->artisan('v2:demo-uat')->assertFailed();
        $this->refreshApplication();
    }
}
