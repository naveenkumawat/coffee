<?php

declare(strict_types=1);

use App\Enums\IngredientUnit;
use App\Enums\OrderStatus;
use App\Enums\PreparationStation;
use App\Enums\ProductServingUnit;
use App\Enums\WebsiteSettingKey;
use App\Models\CafeTable;
use App\Models\DiningSession;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\Recipe;
use App\Models\RecipeLine;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\Dining\DiningSessionServiceInterface;
use App\Services\Order\OrderServiceInterface;
use App\Transfers\Order\OrderTransfer;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

$mode = $argv[1] ?? '';
$stateFile = $argv[2] ?? '';

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.default') === 'sqlite') {
    DB::statement('PRAGMA journal_mode = WAL');
    DB::statement('PRAGMA busy_timeout = 8000');
}

$putSetting = static function (WebsiteSettingKey $key, string $value): void {
    WebsiteSetting::query()->updateOrCreate(
        ['key' => $key->value],
        [
            'section' => $key->section(),
            'value_type' => $key->valueType(),
            'value' => $value,
        ],
    );
};

if ($mode === 'setup') {
    $putSetting(WebsiteSettingKey::FulfilmentDineInEnabled, '1');
    $putSetting(WebsiteSettingKey::OrderingManualClosed, '0');
    $putSetting(WebsiteSettingKey::TaxEnabled, '0');

    $waiter = User::factory()->waiter()->create();
    $customer = User::factory()->customer()->create(['phone' => '9111000099']);
    $beans = Ingredient::factory()->create([
        'current_stock' => '10.000',
        'measurement_unit' => IngredientUnit::Gram,
        'base_measurement_unit' => IngredientUnit::Gram,
        'is_active' => true,
    ]);
    $category = ProductCategory::factory()->create();
    $product = Product::factory()->create([
        'product_category_id' => $category->id,
        'name' => 'Race Espresso',
        'is_active' => true,
        'is_available' => true,
        'preparation_station' => PreparationStation::Bar,
    ]);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'price' => '5.00',
        'is_active' => true,
        'is_available' => true,
        'serving_size_value' => '30.000',
        'serving_size_unit' => ProductServingUnit::Milliliter,
    ]);
    $recipe = Recipe::query()->create(['product_variant_id' => $variant->id, 'is_active' => true]);
    RecipeLine::query()->create([
        'recipe_id' => $recipe->id,
        'ingredient_id' => $beans->id,
        'quantity' => '10.000',
        'measurement_unit' => IngredientUnit::Gram->value,
        'base_quantity' => '10.000',
        'base_measurement_unit' => IngredientUnit::Gram->value,
        'sort_order' => 1,
    ]);
    $dining = $app->make(DiningSessionServiceInterface::class);
    $sessionA = $dining->startSession(CafeTable::factory()->create(['is_active' => true, 'code' => 'PA']), null, $waiter);
    $sessionB = $dining->startSession(CafeTable::factory()->create(['is_active' => true, 'code' => 'PB']), null, $waiter);

    file_put_contents($stateFile, json_encode([
        'waiter_id' => $waiter->id,
        'customer_id' => $customer->id,
        'variant_id' => $variant->id,
        'ingredient_id' => $beans->id,
        'session_a' => $sessionA->id,
        'session_b' => $sessionB->id,
        'token' => 'rc1-parallel-token',
    ]));
    fwrite(STDOUT, "setup-ok\n");
    exit(0);
}

$state = json_decode((string) file_get_contents($stateFile), true, 512, JSON_THROW_ON_ERROR);
$dining = $app->make(DiningSessionServiceInterface::class);
$orders = $app->make(OrderServiceInterface::class);

if ($mode === 'round-a' || $mode === 'round-b') {
    $waiter = User::query()->findOrFail($state['waiter_id']);
    $session = DiningSession::query()->findOrFail($mode === 'round-a' ? $state['session_a'] : $state['session_b']);
    try {
        $order = $orders->placeDiningRound($waiter, $session, [
            ['product_variant_id' => (int) $state['variant_id'], 'quantity' => 1],
        ]);
        $order = $dining->acceptRound($session, $order, $waiter);
        fwrite(STDOUT, 'ok:'.$order->id."\n");
    } catch (ValidationException $e) {
        fwrite(STDOUT, 'fail:'.json_encode($e->errors())."\n");
    } catch (Throwable $e) {
        fwrite(STDOUT, 'error:'.$e->getMessage()."\n");
        exit(1);
    }
    exit(0);
}

if ($mode === 'checkout-a' || $mode === 'checkout-b') {
    $customer = User::query()->findOrFail($state['customer_id']);
    $transfer = new OrderTransfer;
    $transfer->setCustomerId((int) $customer->id);
    $transfer->setCheckoutToken((string) $state['token']);
    $transfer->setCustomerName($customer->name);
    $transfer->setCustomerEmail($customer->email);
    $transfer->setCustomerPhone($customer->phone);
    $transfer->setPickupName($customer->name);
    $transfer->setPickupPhone($customer->phone);
    $transfer->setFulfilmentMethod('takeaway');
    $transfer->setPaymentMethod('manual');
    $transfer->setItems([['product_variant_id' => (int) $state['variant_id'], 'quantity' => 1]]);
    $order = $orders->store($customer, $transfer);
    fwrite(STDOUT, 'ok:'.$order->id."\n");
    exit(0);
}

if ($mode === 'assert') {
    fwrite(STDOUT, json_encode([
        'stock' => (string) Ingredient::query()->findOrFail($state['ingredient_id'])->current_stock,
        'accepted' => Order::query()->where('status', OrderStatus::Accepted)->count(),
        'token_orders' => Order::query()->where('checkout_token', $state['token'])->count(),
    ])."\n");
    exit(0);
}

fwrite(STDERR, "unknown mode {$mode}\n");
exit(1);
