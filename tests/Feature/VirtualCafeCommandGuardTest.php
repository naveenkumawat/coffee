<?php

namespace Tests\Feature;

use App\Support\VirtualCafe\VirtualCafeDatabase;
use Illuminate\Support\Facades\Storage;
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

    public function test_clears_database_url_overrides_before_connect(): void
    {
        putenv('DB_URL=mysql://root@127.0.0.1/coffee');
        putenv('DATABASE_URL=mysql://root@127.0.0.1/coffee');
        $_ENV['DB_URL'] = 'mysql://root@127.0.0.1/coffee';
        $_SERVER['DATABASE_URL'] = 'mysql://root@127.0.0.1/coffee';
        config(['database.connections.mysql.url' => 'mysql://root@127.0.0.1/coffee']);

        $db = new VirtualCafeDatabase;
        $db->clearDatabaseUrlOverrides();

        $this->assertFalse(getenv('DB_URL'));
        $this->assertFalse(getenv('DATABASE_URL'));
        $this->assertArrayNotHasKey('DB_URL', $_ENV);
        $this->assertNull(config('database.connections.mysql.url'));
    }

    public function test_refuses_to_drop_existing_unowned_prefixed_schema(): void
    {
        $db = new VirtualCafeDatabase;

        $db->mayDropExistingSchema(false, 0, false);
        $db->mayDropExistingSchema(true, 0, false);
        $db->mayDropExistingSchema(true, 12, true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unowned schema');
        $db->mayDropExistingSchema(true, 12, false);
    }

    public function test_cleanup_does_not_delete_public_website_files(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put(VirtualCafeDatabase::QR_PATH, 'qr');
        Storage::disk('public')->put('website/virtual-cafe-test-only-qr.png', 'legacy');

        $db = new VirtualCafeDatabase;
        $db->removeTestOnlyQr();

        Storage::disk('local')->assertMissing(VirtualCafeDatabase::QR_PATH);
        Storage::disk('public')->assertExists('website/virtual-cafe-test-only-qr.png');
    }
}
