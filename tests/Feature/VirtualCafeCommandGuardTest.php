<?php

namespace Tests\Feature;

use App\Support\VirtualCafe\VirtualCafeDatabase;
use RuntimeException;
use Tests\TestCase;

class VirtualCafeCommandGuardTest extends TestCase
{
    public function test_refuses_protected_and_unprefixed_database_names(): void
    {
        $db = new VirtualCafeDatabase;

        $this->expectException(RuntimeException::class);
        $db->assertDatabaseName('coffee');
    }

    public function test_refuses_names_that_do_not_use_virtual_prefix(): void
    {
        $db = new VirtualCafeDatabase;

        try {
            $db->assertDatabaseName('orders_copy');
            $this->fail('Expected refusal');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('coffee_virtual_', $e->getMessage());
        }
    }

    public function test_accepts_virtual_cafe_name(): void
    {
        $db = new VirtualCafeDatabase;
        $db->assertDatabaseName('coffee_virtual_cafe');
        $this->assertSame('coffee_virtual_cafe', $db->defaultName());
    }

    public function test_cleanup_action_is_registered(): void
    {
        $this->artisan('coffee:virtual-cafe', ['action' => 'nope', '--database' => 'coffee_virtual_cafe'])
            ->assertFailed();
    }

    public function test_test_only_qr_is_isolated_from_public_website_disk(): void
    {
        $db = new VirtualCafeDatabase;

        $this->assertSame('virtual-cafe/test-only-qr.png', $db->qrPath());
        $this->assertStringNotContainsString('website/', $db->qrPath());
    }

    public function test_refuses_production_environment(): void
    {
        $this->app['env'] = 'production';

        $db = new VirtualCafeDatabase;

        try {
            $db->assertSafeEnvironment();
            $this->fail('Expected refusal');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('local/testing only', $e->getMessage());
        }
    }

    public function test_artisan_refuses_protected_database_option(): void
    {
        $this->artisan('coffee:virtual-cafe', ['action' => 'setup', '--database' => 'coffee'])
            ->assertFailed();
        $this->artisan('coffee:virtual-cafe', ['action' => 'cleanup', '--database' => 'mysql'])
            ->assertFailed();
    }
}
