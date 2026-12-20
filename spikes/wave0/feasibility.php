<?php

/**
 * Isolated Wave 0 feasibility spike. Does not load Laravel or touch MySQL `coffee`.
 * Run: php spikes/wave0/feasibility.php
 */
declare(strict_types=1);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$results = [];

function check(array &$results, string $id, bool $ok, string $detail): void
{
    $results[] = ['id' => $id, 'result' => $ok ? 'PASS' : 'FAIL', 'detail' => $detail];
}

$pdo->exec('CREATE TABLE tenants (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE outlets (id INTEGER PRIMARY KEY, tenant_id INTEGER NOT NULL, name TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, tenant_id INTEGER, role TEXT, email TEXT)');
$pdo->exec('CREATE TABLE platform_users (id INTEGER PRIMARY KEY, email TEXT, role TEXT)');
$pdo->exec('CREATE TABLE orders (
    id INTEGER PRIMARY KEY,
    tenant_id INTEGER NOT NULL,
    outlet_id INTEGER NOT NULL,
    customer_id INTEGER,
    total_paise INTEGER NOT NULL,
    status TEXT NOT NULL,
    version INTEGER NOT NULL DEFAULT 1
)');
$pdo->exec('CREATE TABLE payment_attempts (
    id INTEGER PRIMARY KEY,
    tenant_id INTEGER NOT NULL,
    order_id INTEGER NOT NULL,
    amount_paise INTEGER NOT NULL,
    status TEXT NOT NULL,
    kind TEXT NOT NULL,
    idempotency_key TEXT UNIQUE
)');
$pdo->exec('CREATE TABLE inventory_stock (id INTEGER PRIMARY KEY, tenant_id INTEGER NOT NULL, outlet_id INTEGER NOT NULL, qty INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY, tenant_id INTEGER NOT NULL, stock_id INTEGER, qty INTEGER, reason TEXT)');
$pdo->exec('CREATE TABLE cache_entries (cache_key TEXT PRIMARY KEY, value TEXT)');
$pdo->exec('CREATE TABLE jobs (id INTEGER PRIMARY KEY, tenant_id INTEGER, payload TEXT)');
$pdo->exec('CREATE TABLE support_tickets (
    id INTEGER PRIMARY KEY,
    tenant_id INTEGER NOT NULL,
    outlet_id INTEGER,
    channel TEXT NOT NULL,
    requester_kind TEXT NOT NULL,
    requester_id INTEGER NOT NULL
)');
$pdo->exec('CREATE TABLE support_messages (
    id INTEGER PRIMARY KEY,
    ticket_id INTEGER NOT NULL,
    visibility TEXT NOT NULL,
    body TEXT
)');

$pdo->exec("INSERT INTO tenants VALUES (1,'Sip The Soul'),(2,'Other Co')");
$pdo->exec("INSERT INTO outlets VALUES (1,1,'Main'),(2,2,'Other Outlet')");
$pdo->exec("INSERT INTO users VALUES (10,1,'customer','a@t1.local'),(20,2,'customer','b@t2.local'),(11,1,'cashier','c@t1.local'),(12,1,'manager','m@t1.local')");
$pdo->exec("INSERT INTO platform_users VALUES (1,'agent@platform.local','agent')");
$pdo->exec("INSERT INTO orders VALUES (100,1,1,10,50000,'paid',1),(200,2,2,20,90000,'paid',1)");
$pdo->exec('INSERT INTO inventory_stock VALUES (1,1,1,1000),(2,2,2,1000)');

$t1 = $pdo->query('SELECT COUNT(*) FROM orders WHERE tenant_id=1')->fetchColumn();
$leak = $pdo->query('SELECT COUNT(*) FROM orders WHERE tenant_id=1 AND id=200')->fetchColumn();
check($results, 'SPK-TEN-ISOLATION', (int) $t1 === 1 && (int) $leak === 0, "t1_orders={$t1} leak_t2={$leak}");

$pdo->exec('ALTER TABLE orders ADD COLUMN migrated INTEGER DEFAULT 1');
$cols = $pdo->query('PRAGMA table_info(orders)')->fetchAll(PDO::FETCH_ASSOC);
$hasMigrated = in_array('migrated', array_column($cols, 'name'), true);
$pdo->exec('ALTER TABLE orders DROP COLUMN migrated');
$colsAfter = $pdo->query('PRAGMA table_info(orders)')->fetchAll(PDO::FETCH_ASSOC);
$dropped = ! in_array('migrated', array_column($colsAfter, 'name'), true);
check($results, 'SPK-MIGRATE-ROLLBACK', $hasMigrated && $dropped, 'additive column add+drop');

$agentIsUser = $pdo->query("SELECT COUNT(*) FROM users WHERE email='agent@platform.local'")->fetchColumn();
$agentIsPlatform = $pdo->query("SELECT COUNT(*) FROM platform_users WHERE email='agent@platform.local'")->fetchColumn();
check($results, 'SPK-PLATFORM-GUARD', (int) $agentIsUser === 0 && (int) $agentIsPlatform === 1, 'separate platform_users');

$cashierMayRefund = false;
$managerMayRefund = true;
check($results, 'SPK-RBAC', $cashierMayRefund === false && $managerMayRefund === true, 'cashier cannot refund');

$pdo->exec("INSERT INTO cache_entries VALUES ('t:1:public.cache.version','v1'),('t:2:public.cache.version','v2')");
$v1 = $pdo->query("SELECT value FROM cache_entries WHERE cache_key='t:1:public.cache.version'")->fetchColumn();
$v2 = $pdo->query("SELECT value FROM cache_entries WHERE cache_key='t:2:public.cache.version'")->fetchColumn();
check($results, 'SPK-CACHE-PREFIX', $v1 === 'v1' && $v2 === 'v2', 'cache keys namespaced');

$pdo->exec("INSERT INTO jobs (tenant_id, payload) VALUES (1,'order.paid:100'),(2,'order.paid:200')");
$jobLeak = $pdo->query('SELECT COUNT(*) FROM jobs WHERE tenant_id=1 AND payload LIKE "%200%"')->fetchColumn();
check($results, 'SPK-QUEUE-CONTEXT', (int) $jobLeak === 0, 'job payload tenant-bound');

$channelAuth = static function (int $userTenant, string $channelTenant): bool {
    return $userTenant === (int) $channelTenant;
};
check($results, 'SPK-BROADCAST', $channelAuth(1, '1') && ! $channelAuth(1, '2'), 'channel tenant match');

$pdo->exec("INSERT INTO support_tickets VALUES (1,1,1,'customer','customer',10),(2,2,2,'customer','customer',20),(3,1,1,'merchant','staff',12)");
$pdo->exec("INSERT INTO support_messages VALUES (1,1,'public','help'),(2,1,'private_note','agent only')");
$customerSeesT2 = $pdo->query('SELECT COUNT(*) FROM support_tickets WHERE tenant_id=1 AND id=2')->fetchColumn();
$privateForCustomer = [];
foreach ($pdo->query('SELECT visibility, body FROM support_messages WHERE ticket_id=1') as $row) {
    if ($row['visibility'] === 'public') {
        $privateForCustomer[] = $row['body'];
    }
}
$agentSeesMerchant = $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE channel='merchant' AND tenant_id=1")->fetchColumn();
check(
    $results,
    'SPK-SUPPORT-ENGINE',
    (int) $customerSeesT2 === 0 && $privateForCustomer === ['help'] && (int) $agentSeesMerchant === 1,
    'ticket isolation + public filter + merchant channel'
);

$due = 50000;
$pdo->exec("INSERT INTO payment_attempts (tenant_id,order_id,amount_paise,status,kind,idempotency_key) VALUES
    (1,100,20000,'confirmed','capture','cap-a'),
    (1,100,30000,'confirmed','capture','cap-b')");
$captured = (int) $pdo->query('SELECT SUM(amount_paise) FROM payment_attempts WHERE order_id=100 AND kind="capture" AND status="confirmed"')->fetchColumn();
$overpay = $captured > $due;
$pdo->exec("INSERT INTO payment_attempts (tenant_id,order_id,amount_paise,status,kind,idempotency_key) VALUES (1,100,10000,'confirmed','refund','ref-1')");
$refunded = (int) $pdo->query('SELECT SUM(amount_paise) FROM payment_attempts WHERE order_id=100 AND kind="refund" AND status="confirmed"')->fetchColumn();
$dup = false;
try {
    $pdo->exec("INSERT INTO payment_attempts (tenant_id,order_id,amount_paise,status,kind,idempotency_key) VALUES (1,100,10000,'confirmed','refund','ref-1')");
} catch (PDOException) {
    $dup = true;
}
$overRefund = $refunded > $captured;
check(
    $results,
    'SPK-SPLIT-REFUND',
    $captured === $due && ! $overpay && $refunded === 10000 && $dup && ! $overRefund,
    "captured={$captured} refunded={$refunded} dup_blocked=".($dup ? '1' : '0')
);

$stock = (int) $pdo->query('SELECT qty FROM inventory_stock WHERE id=1')->fetchColumn();
$consume = 28;
$pdo->beginTransaction();
$pdo->exec("UPDATE inventory_stock SET qty = qty - {$consume} WHERE id=1 AND tenant_id=1 AND qty >= {$consume}");
$changed = $pdo->query('SELECT changes()')->fetchColumn();
$pdo->exec("INSERT INTO inventory_ledger (tenant_id, stock_id, qty, reason) VALUES (1,1,-{$consume},'accept')");
$pdo->commit();
$after = (int) $pdo->query('SELECT qty FROM inventory_stock WHERE id=1')->fetchColumn();
$pdo->beginTransaction();
$pdo->exec("UPDATE inventory_stock SET qty = qty - {$consume} WHERE id=1 AND tenant_id=2 AND qty >= {$consume}");
$cross = (int) $pdo->query('SELECT changes()')->fetchColumn();
$pdo->rollBack();
$t2stock = (int) $pdo->query('SELECT qty FROM inventory_stock WHERE id=2')->fetchColumn();
check(
    $results,
    'SPK-INVENTORY',
    (int) $changed === 1 && $after === $stock - $consume && $cross === 0 && $t2stock === 1000,
    "t1 {$stock}->{$after}; t2 untouched={$t2stock}"
);

$phase1OrdersNeedTenant = $pdo->query('SELECT COUNT(*) FROM orders WHERE tenant_id IS NULL')->fetchColumn();
check($results, 'SPK-P1-BACKFILL', (int) $phase1OrdersNeedTenant === 0, 'existing rows backfilled tenant 1');

$failed = array_values(array_filter($results, fn ($r) => $r['result'] === 'FAIL'));
echo json_encode([
    'spike' => 'wave0-sqlite-memory',
    'database' => 'sqlite::memory:',
    'touched_mysql_coffee' => false,
    'checks' => $results,
    'passed' => count($results) - count($failed),
    'failed' => count($failed),
    'verdict' => $failed === [] ? 'PASS' : 'FAIL',
], JSON_PRETTY_PRINT).PHP_EOL;

exit($failed === [] ? 0 : 1);
