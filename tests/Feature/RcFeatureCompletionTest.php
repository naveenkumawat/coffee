<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Audit\StaffAuditService;
use App\Services\Automation\ChannelAutomationService;
use App\Services\Edge\EdgeRuntimeService;
use App\Services\Reporting\NamedReportCatalog;
use App\Services\Security\FraudGuardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RcFeatureCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_named_reports_edge_runtime_audit_and_automation(): void
    {
        $this->assertSame('sales_total', app(NamedReportCatalog::class)->metricFor('R-SALES-01'));
        $this->assertCount(10, NamedReportCatalog::all());

        $path = sys_get_temp_dir().'/coffee-edge-'.uniqid().'.sqlite';
        $runtime = app(EdgeRuntimeService::class);
        $runtime->boot($path);
        $first = $runtime->persist('pos.cash_sale', ['total' => '10.00'], 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa');
        $dup = $runtime->persist('pos.cash_sale', ['total' => '10.00'], 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa');
        $this->assertFalse($first['duplicated']);
        $this->assertTrue($dup['duplicated']);
        $this->assertCount(1, $runtime->pending());
        $runtime->ack($first['event_id']);
        $this->assertCount(0, $runtime->pending());
        @unlink($path);

        $auto = app(ChannelAutomationService::class);
        $this->assertTrue($auto->diningAutoAcceptEnabled());
        $auto->enableDiningAutoAccept(false);
        $this->assertFalse($auto->diningAutoAcceptEnabled());

        $pack = app(StaffAuditService::class)->pack();
        $this->assertSame('pos.ticket.voided', $pack[0]['action']);

        $this->artisan('edge:runtime', ['--path' => sys_get_temp_dir().'/coffee-edge-cmd.sqlite'])
            ->assertSuccessful();
    }

    public function test_menu_board_named_reports_and_self_service_empty(): void
    {
        $owner = User::factory()->owner()->create(['outlet_id' => 1]);
        $barista = User::factory()->barista()->create(['outlet_id' => 1]);
        $this->get(route('display.menu'))->assertOk()->assertSee('No published items');
        $this->actingAs($owner, 'admin')->get(route('administrator.reports.named.index'))->assertOk()->assertSee('Named reports');
        $this->actingAs($barista, 'admin')->get(route('workforce.me'))->assertOk()->assertSee('No employee profile');
        $this->actingAs(User::factory()->waiter()->create(), 'admin')
            ->get(route('administrator.reports.named.index'))
            ->assertForbidden();
        $this->assertInstanceOf(FraudGuardService::class, app(FraudGuardService::class));
    }
}
