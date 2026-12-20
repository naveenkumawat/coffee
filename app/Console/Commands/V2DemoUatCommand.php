<?php

namespace App\Console\Commands;

use Database\Seeders\DemoUatSeeder;
use Illuminate\Console\Command;

class V2DemoUatCommand extends Command
{
    protected $signature = 'v2:demo-uat
                            {--reset : migrate:fresh the isolated UAT database before seeding}
                            {--database=coffee_v2_uat_iso : Required database name for --reset}';

    protected $description = 'Resettable V2 UAT/demo seed. Refuses the live coffee database.';

    public function handle(): int
    {
        $connection = (string) config('database.default');
        $database = (string) config('database.connections.'.$connection.'.database');

        if ($database === 'coffee') {
            $this->error('Refusing to seed the live coffee database.');

            return self::FAILURE;
        }

        if ($this->option('reset')) {
            $expected = (string) $this->option('database');
            if ($database !== $expected && $database !== ':memory:' && ! str_contains($database, 'v2_uat')) {
                $this->error('Reset allowed only on '.$expected.' (current: '.$database.').');

                return self::FAILURE;
            }

            $this->call('migrate:fresh', ['--force' => true, '--no-interaction' => true]);
            $this->call('cache:clear');
        }

        $this->call('db:seed', [
            '--class' => DemoUatSeeder::class,
            '--force' => true,
            '--no-interaction' => true,
        ]);

        $this->newLine();
        $this->info('UAT password: '.DemoUatSeeder::PASSWORD);
        $this->table(['Role', 'Email'], [
            ['Harbour owner', 'harbour.owner@demo.test'],
            ['Harbour cashier', 'harbour.cashier@demo.test'],
            ['Harbour waiter', 'harbour.waiter@demo.test'],
            ['Harbour chef', 'harbour.chef@demo.test'],
            ['Harbour operator', 'harbour.operator@demo.test'],
            ['Garden owner', 'garden.owner@demo.test'],
            ['Platform admin', 'platform.admin@demo.test'],
            ['Platform agent', 'platform.agent@demo.test'],
            ['Customer', 'harbour.guest@demo.test'],
        ]);

        return self::SUCCESS;
    }
}
