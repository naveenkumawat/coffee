<?php

namespace Database\Seeders;

use App\Enums\ProductServingUnit;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RcIsolatedSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        foreach ([
            ['email' => 'rc.owner@example.test', 'name' => 'RC Owner', 'role' => UserRole::Owner, 'phone' => '9000000101'],
            ['email' => 'rc.cashier@example.test', 'name' => 'RC Cashier', 'role' => UserRole::Cashier, 'phone' => '9000000102'],
            ['email' => 'rc.manager@example.test', 'name' => 'RC Manager', 'role' => UserRole::Manager, 'phone' => '9000000103'],
        ] as $row) {
            User::query()->updateOrCreate(
                ['email' => $row['email']],
                [
                    'name' => $row['name'],
                    'phone' => $row['phone'],
                    'role' => $row['role'],
                    'is_active' => true,
                    'password' => Hash::make(self::PASSWORD),
                    'email_verified_at' => now(),
                    'tenant_id' => 1,
                    'outlet_id' => 1,
                ],
            );
        }

        $category = ProductCategory::query()->updateOrCreate(
            ['slug' => 'rc-espresso'],
            ['name' => 'RC Espresso', 'is_active' => true, 'sort_order' => 1],
        );

        $product = Product::query()->updateOrCreate(
            ['slug' => 'rc-americano'],
            [
                'product_category_id' => $category->id,
                'name' => 'RC Americano',
                'is_active' => true,
                'is_available' => true,
            ],
        );

        ProductVariant::query()->updateOrCreate(
            ['product_id' => $product->id, 'name' => 'Regular'],
            [
                'serving_size_value' => '300.000',
                'serving_size_unit' => ProductServingUnit::Milliliter,
                'price' => '10.00',
                'is_active' => true,
                'is_available' => true,
            ],
        );
    }
}
