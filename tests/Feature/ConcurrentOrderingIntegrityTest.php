<?php

namespace Tests\Feature;

use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentOrderingIntegrityTest extends TestCase
{
    public function test_parallel_processes_do_not_oversell_or_duplicate_checkout_tokens(): void
    {
        $database = 'coffee_rc1_parallel_'.getmypid();
        $mysql = config('database.connections.mysql');
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s', $mysql['host'], $mysql['port'] ?: 3306),
            $mysql['username'],
            $mysql['password'],
        );
        $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $state = storage_path('framework/testing/rc1-concurrent-'.getmypid().'.json');
        $env = $this->workerEnv($database, $mysql);

        try {
            $migrate = new Process(
                [PHP_BINARY, 'artisan', 'migrate', '--force', '--no-interaction'],
                base_path(),
                $env,
                null,
                120,
            );
            $migrate->mustRun();

            $setup = $this->runWorker(['setup', $state], $env);
            $setup->mustRun();
            $this->assertSame("setup-ok\n", $setup->getOutput());

            $roundA = $this->runWorker(['round-a', $state], $env);
            $roundB = $this->runWorker(['round-b', $state], $env);
            $roundA->start();
            $roundB->start();
            $roundA->wait();
            $roundB->wait();
            $this->assertSame(0, $roundA->getExitCode(), $roundA->getErrorOutput().$roundA->getOutput());
            $this->assertSame(0, $roundB->getExitCode(), $roundB->getErrorOutput().$roundB->getOutput());
            $roundOut = trim($roundA->getOutput()."\n".$roundB->getOutput());
            $this->assertSame(1, substr_count($roundOut, 'ok:'), $roundOut);
            $this->assertSame(1, substr_count($roundOut, 'fail:'), $roundOut);

            $checkoutA = $this->runWorker(['checkout-a', $state], $env);
            $checkoutB = $this->runWorker(['checkout-b', $state], $env);
            $checkoutA->start();
            $checkoutB->start();
            $checkoutA->wait();
            $checkoutB->wait();
            $this->assertSame(0, $checkoutA->getExitCode(), $checkoutA->getErrorOutput().$checkoutA->getOutput());
            $this->assertSame(0, $checkoutB->getExitCode(), $checkoutB->getErrorOutput().$checkoutB->getOutput());
            $checkoutIds = [];
            foreach ([$checkoutA->getOutput(), $checkoutB->getOutput()] as $line) {
                $this->assertStringStartsWith('ok:', $line);
                $checkoutIds[] = trim(substr($line, 3));
            }
            $this->assertCount(1, array_unique($checkoutIds), json_encode($checkoutIds));

            $assert = $this->runWorker(['assert', $state], $env);
            $assert->mustRun();
            $summary = json_decode($assert->getOutput(), true);
            $this->assertSame('0.000', $summary['stock']);
            $this->assertSame(1, $summary['accepted']);
            $this->assertSame(1, $summary['token_orders']);
        } finally {
            $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
            @unlink($state);
        }
    }

    /**
     * @param  list<string>  $args
     * @param  array<string, string>  $env
     */
    protected function runWorker(array $args, array $env): Process
    {
        return new Process(
            [PHP_BINARY, base_path('tests/Fixtures/concurrent_integrity_worker.php'), ...$args],
            base_path(),
            $env,
            null,
            60,
        );
    }

    /**
     * @param  array<string, mixed>  $mysql
     * @return array<string, string>
     */
    protected function workerEnv(string $database, array $mysql): array
    {
        $env = $_ENV;
        $env['DB_CONNECTION'] = 'mysql';
        $env['DB_DATABASE'] = $database;
        $env['DB_HOST'] = (string) $mysql['host'];
        $env['DB_PORT'] = (string) ($mysql['port'] ?: 3306);
        $env['DB_USERNAME'] = (string) $mysql['username'];
        $env['DB_PASSWORD'] = (string) $mysql['password'];
        $env['DB_URL'] = '';
        $env['APP_ENV'] = 'testing';
        $env['QUEUE_CONNECTION'] = 'sync';
        $env['CACHE_STORE'] = 'array';
        $env['SESSION_DRIVER'] = 'array';
        $env['MAIL_MAILER'] = 'array';

        return $env;
    }
}
