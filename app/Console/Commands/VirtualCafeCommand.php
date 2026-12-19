<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Enums\WebsiteSettingKey;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Support\VirtualCafe\VirtualCafeDatabase;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class VirtualCafeCommand extends Command
{
    protected $signature = 'coffee:virtual-cafe
        {action : setup, simulate, cleanup, or status}
        {--database=coffee_virtual_cafe : Isolated MySQL schema (must start with coffee_virtual_)}';

    protected $description = 'Local/testing-only virtual café: isolated DB setup, simulation, and cleanup. Never touches `coffee`.';

    public function handle(VirtualCafeDatabase $virtualCafe): int
    {
        $action = strtolower((string) $this->argument('action'));
        $database = (string) $this->option('database');

        try {
            $virtualCafe->assertSafeEnvironment();
            $virtualCafe->assertDatabaseName($database);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return match ($action) {
            'setup' => $this->setup($virtualCafe, $database),
            'simulate' => $this->simulate($virtualCafe, $database),
            'cleanup' => $this->cleanup($virtualCafe, $database),
            'status' => $this->status($virtualCafe, $database),
            default => $this->invalidAction(),
        };
    }

    private function setup(VirtualCafeDatabase $virtualCafe, string $database): int
    {
        $this->info('Resetting isolated database '.$database);
        $virtualCafe->setupFresh($database);
        $this->configureDemoPayments($virtualCafe->qrPath());
        $this->info('Seeded virtual café. TEST ONLY QR at local disk '.$virtualCafe->qrPath());
        $this->line('Simulate: php artisan coffee:virtual-cafe simulate');
        $this->line('Cleanup: php artisan coffee:virtual-cafe cleanup');

        return self::SUCCESS;
    }

    private function simulate(VirtualCafeDatabase $virtualCafe, string $database): int
    {
        $setup = $this->setup($virtualCafe, $database);
        if ($setup !== self::SUCCESS) {
            return $setup;
        }

        $env = $this->isolatedProcessEnv($database);
        $process = new Process(
            [PHP_BINARY, 'artisan', 'test', '--compact', 'tests/Feature/VirtualCafeSimulationTest.php'],
            base_path(),
            $env,
            null,
            300,
        );
        $process->run(function (string $type, string $buffer): void {
            $this->output->write($buffer);
        });

        return $process->isSuccessful() ? self::SUCCESS : self::FAILURE;
    }

    private function cleanup(VirtualCafeDatabase $virtualCafe, string $database): int
    {
        $virtualCafe->removeTestOnlyQr();
        $virtualCafe->dropDatabase($database);
        $this->info('Dropped '.$database.' and isolated TEST ONLY QR file.');

        return self::SUCCESS;
    }

    private function status(VirtualCafeDatabase $virtualCafe, string $database): int
    {
        $this->line($virtualCafe->schemaExists($database)
            ? 'Database '.$database.' exists.'
            : 'Database '.$database.' does not exist.');

        return self::SUCCESS;
    }

    private function configureDemoPayments(string $qrPath): void
    {
        $pairs = [
            [WebsiteSettingKey::PaymentCashEnabled, '1'],
            [WebsiteSettingKey::PaymentManualUpiEnabled, '1'],
            [WebsiteSettingKey::PaymentRazorpayEnabled, '0'],
            [WebsiteSettingKey::PaymentPayuEnabled, '0'],
            [WebsiteSettingKey::PaymentPaytmEnabled, '0'],
            [WebsiteSettingKey::PaymentPhonepeEnabled, '0'],
            [WebsiteSettingKey::PaymentUpiId, 'virtualcafe.test@upi.invalid'],
            [WebsiteSettingKey::PaymentInstructions, 'TEST ONLY — SIMULATED payment. Do not send real money.'],
            [WebsiteSettingKey::PaymentQrImagePath, $qrPath],
            [WebsiteSettingKey::FulfilmentDineInEnabled, '1'],
            [WebsiteSettingKey::OrderingManualClosed, '0'],
        ];

        foreach ($pairs as [$key, $value]) {
            WebsiteSetting::query()->updateOrCreate(
                ['key' => $key->value],
                [
                    'section' => $key->section(),
                    'value_type' => $key->valueType(),
                    'value' => $value,
                ],
            );
        }

        User::query()->where('role', UserRole::Customer->value)->update([
            'cash_takeaway_allowed' => true,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function isolatedProcessEnv(string $database): array
    {
        $env = [];
        foreach (array_merge($_SERVER, $_ENV) as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $env[$key] = $value;
            }
        }

        $path = getenv('PATH');
        if (is_string($path) && $path !== '') {
            $env['PATH'] = $path;
        }

        $env['VIRTUAL_CAFE_RUN'] = '1';
        $env['VIRTUAL_CAFE_DATABASE'] = $database;
        $env['APP_ENV'] = 'testing';
        $env['CACHE_STORE'] = 'array';
        $env['QUEUE_CONNECTION'] = 'sync';
        $env['SESSION_DRIVER'] = 'array';
        $env['MAIL_MAILER'] = 'array';
        $env['BROADCAST_CONNECTION'] = 'reverb';
        $env['REVERB_APP_ID'] = $env['REVERB_APP_ID'] ?? 'test-reverb-app';
        $env['REVERB_APP_KEY'] = $env['REVERB_APP_KEY'] ?? 'test-reverb-key';
        $env['REVERB_APP_SECRET'] = $env['REVERB_APP_SECRET'] ?? 'test-reverb-secret';

        return $env;
    }

    private function invalidAction(): int
    {
        $this->error('Action must be setup, simulate, cleanup, or status.');

        return self::FAILURE;
    }
}
