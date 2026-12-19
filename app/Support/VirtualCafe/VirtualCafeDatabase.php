<?php

namespace App\Support\VirtualCafe;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Throwable;

final class VirtualCafeDatabase
{
    public const DEFAULT_NAME = 'coffee_virtual_cafe';

    public const MARKER_DIR = 'virtual-cafe';

    public const QR_PATH = 'virtual-cafe/test-only-qr.png';

    public const OWNERSHIP_TABLE = 'virtual_cafe_ownership';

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

    /**
     * @var list<string>
     */
    private const DATABASE_URL_KEYS = ['DB_URL', 'DATABASE_URL'];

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

    public function clearDatabaseUrlOverrides(): void
    {
        foreach (self::DATABASE_URL_KEYS as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        config([
            'database.connections.mysql.url' => null,
            'database.connections.sqlite.url' => null,
        ]);
    }

    /**
     * Existing schemas without an ownership marker must not be dropped, even with the permitted prefix.
     */
    public function mayDropExistingSchema(bool $exists, int $tableCount, bool $hasOwnershipMarker): void
    {
        if (! $exists || $tableCount === 0) {
            return;
        }

        if ($hasOwnershipMarker) {
            return;
        }

        throw new RuntimeException(
            'Refusing to drop existing unowned schema even though the name uses the coffee_virtual_ prefix.',
        );
    }

    public function ownershipToken(string $database): string
    {
        $this->assertDatabaseName($database);

        return hash('sha256', 'virtual-cafe-owned:'.$database);
    }

    public function setupFresh(string $database): void
    {
        $this->assertSafeEnvironment();
        $this->assertDatabaseName($database);
        $this->clearDatabaseUrlOverrides();
        $this->assertDisposableDrop($database);
        $this->dropDatabase($database);
        $this->createDatabase($database);
        $this->markOwned($database);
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
        $this->assertDisposableDrop($database);
        $this->rootPdo()->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    }

    public function connect(string $database): void
    {
        $this->assertSafeEnvironment();
        $this->assertDatabaseName($database);
        $this->clearDatabaseUrlOverrides();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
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
        $this->verifyConnectedSchema($database);
    }

    public function verifyConnectedSchema(string $database): void
    {
        $row = DB::connection('mysql')->selectOne('select database() as name');
        $actual = is_object($row) ? (string) ($row->name ?? '') : '';

        if ($actual !== $database) {
            throw new RuntimeException(
                'Connected schema `'.$actual.'` does not match isolated `'.$database.'`.',
            );
        }
    }

    public function migrateAndSeed(): void
    {
        $migrate = Artisan::call('migrate', ['--force' => true, '--database' => 'mysql', '--no-interaction' => true]);
        if ($migrate !== 0) {
            throw new RuntimeException('Virtual café migrate failed: '.Artisan::output());
        }

        $seed = Artisan::call('db:seed', ['--force' => true, '--no-interaction' => true]);
        if ($seed !== 0) {
            throw new RuntimeException('Virtual café db:seed failed: '.Artisan::output());
        }
    }

    public function installTestOnlyQr(): string
    {
        Storage::disk('local')->put(self::QR_PATH, $this->testOnlyQrPng());

        return self::QR_PATH;
    }

    public function removeTestOnlyQr(): void
    {
        Storage::disk('local')->delete(self::QR_PATH);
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

    public function tableCount(string $database): int
    {
        $this->assertDatabaseName($database);
        $pdo = $this->rootPdo();

        return (int) $pdo->query(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='.$pdo->quote($database),
        )->fetchColumn();
    }

    public function hasOwnershipMarker(string $database): bool
    {
        if (! $this->schemaExists($database)) {
            return false;
        }

        $pdo = $this->rootPdo();
        $quoted = $pdo->quote($database);
        $hasTable = (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema={$quoted} AND table_name=".$pdo->quote(self::OWNERSHIP_TABLE),
        )->fetchColumn();

        if ($hasTable !== 1) {
            return false;
        }

        try {
            $token = (string) $pdo->query(
                'SELECT token FROM `'.$database.'`.`'.self::OWNERSHIP_TABLE.'` LIMIT 1',
            )->fetchColumn();
        } catch (Throwable) {
            return false;
        }

        return hash_equals($this->ownershipToken($database), $token);
    }

    public function markOwned(string $database): void
    {
        $this->assertDatabaseName($database);
        $pdo = $this->rootPdo();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `'.$database.'`.`'.self::OWNERSHIP_TABLE.'` (
                `token` varchar(64) not null primary key,
                `created_at` timestamp null
            )',
        );
        $statement = $pdo->prepare(
            'INSERT INTO `'.$database.'`.`'.self::OWNERSHIP_TABLE.'` (`token`, `created_at`) VALUES (?, NOW())
             ON DUPLICATE KEY UPDATE `token` = VALUES(`token`)',
        );
        $statement->execute([$this->ownershipToken($database)]);
    }

    public function assertDisposableDrop(string $database): void
    {
        $this->assertDatabaseName($database);
        $this->mayDropExistingSchema(
            $this->schemaExists($database),
            $this->schemaExists($database) ? $this->tableCount($database) : 0,
            $this->hasOwnershipMarker($database),
        );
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
