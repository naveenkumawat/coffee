<?php

namespace App\Support\VirtualCafe;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;

final class VirtualCafeDatabase
{
    public const DEFAULT_NAME = 'coffee_virtual_cafe';

    public const MARKER_DIR = 'virtual-cafe';

    public const QR_PATH = 'virtual-cafe/test-only-qr.png';

    /**
     * @var list<string>
     */
    private const FORBIDDEN_DATABASES = [
        'coffee',
        'mysql',
        'sys',
        'information_schema',
        'performance_schema',
    ];

    public function defaultName(): string
    {
        return self::DEFAULT_NAME;
    }

    public function qrPath(): string
    {
        return self::QR_PATH;
    }

    public function assertSafeEnvironment(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Virtual café commands are local/testing only.');
        }
    }

    public function assertDatabaseName(string $database): void
    {
        $name = strtolower(trim($database));

        if ($name === '' || ! preg_match('/^[a-z][a-z0-9_]{2,63}$/', $name)) {
            throw new RuntimeException('Virtual café database name is invalid.');
        }

        if (in_array($name, self::FORBIDDEN_DATABASES, true)) {
            throw new RuntimeException('Refusing to use protected database `'.$name.'`.');
        }

        if (! str_starts_with($name, 'coffee_virtual_')) {
            throw new RuntimeException('Virtual café database must start with coffee_virtual_.');
        }
    }

    public function setupFresh(string $database): void
    {
        $this->assertSafeEnvironment();
        $this->assertDatabaseName($database);
        $this->dropDatabase($database);
        $this->createDatabase($database);
        $this->connect($database);
        $this->migrateAndSeed();
        $this->installTestOnlyQr();
    }

    public function createDatabase(string $database): void
    {
        $this->assertSafeEnvironment();
        $this->assertDatabaseName($database);

        $this->rootPdo()->exec(
            'CREATE DATABASE IF NOT EXISTS `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
        );
    }

    public function dropDatabase(string $database): void
    {
        $this->assertSafeEnvironment();
        $this->assertDatabaseName($database);
        $this->rootPdo()->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    }

    public function connect(string $database): void
    {
        $this->assertSafeEnvironment();
        $this->assertDatabaseName($database);

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => $database,
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'session.driver' => 'array',
            'mail.default' => 'array',
            'broadcasting.default' => 'reverb',
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::setDefaultConnection('mysql');
    }

    public function migrateAndSeed(): void
    {
        Artisan::call('migrate', ['--force' => true, '--database' => 'mysql', '--no-interaction' => true]);
        Artisan::call('db:seed', ['--force' => true, '--no-interaction' => true]);
    }

    public function installTestOnlyQr(): string
    {
        Storage::disk('local')->put(self::QR_PATH, $this->testOnlyQrPng());

        return self::QR_PATH;
    }

    public function removeTestOnlyQr(): void
    {
        Storage::disk('local')->delete(self::QR_PATH);
        Storage::disk('public')->delete('website/virtual-cafe-test-only-qr.png');
    }

    /**
     * @return array{host: string, port: string, username: string, password: string}
     */
    public function mysqlConfig(): array
    {
        $mysql = config('database.connections.mysql');

        return [
            'host' => (string) $mysql['host'],
            'port' => (string) ($mysql['port'] ?: 3306),
            'username' => (string) $mysql['username'],
            'password' => (string) $mysql['password'],
        ];
    }

    public function rootPdo(): PDO
    {
        $mysql = $this->mysqlConfig();

        return new PDO(
            sprintf('mysql:host=%s;port=%s', $mysql['host'], $mysql['port']),
            $mysql['username'],
            $mysql['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    public function schemaExists(string $database): bool
    {
        $this->assertDatabaseName($database);
        $pdo = $this->rootPdo();
        $count = (int) $pdo->query(
            'SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='.$pdo->quote($database),
        )->fetchColumn();

        return $count === 1;
    }

    private function testOnlyQrPng(): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('GD is required to write the TEST ONLY QR image.');
        }

        $im = imagecreatetruecolor(420, 420);
        $white = imagecolorallocate($im, 255, 255, 240);
        $red = imagecolorallocate($im, 176, 32, 32);
        $black = imagecolorallocate($im, 20, 20, 20);
        imagefilledrectangle($im, 0, 0, 419, 419, $white);
        imagerectangle($im, 8, 8, 411, 411, $red);
        imagestring($im, 5, 70, 180, 'TEST ONLY', $red);
        imagestring($im, 5, 40, 210, 'NOT A REAL PAYMENT QR', $black);
        imagestring($im, 3, 55, 250, 'SIMULATED VIRTUAL CAFE', $black);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        imagedestroy($im);

        return $png;
    }
}
