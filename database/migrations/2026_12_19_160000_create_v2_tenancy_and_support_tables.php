<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @return list<string>
     */
    private function tenantTables(): array
    {
        return [
            'users',
            'orders',
            'order_items',
            'order_item_add_ons',
            'order_preparations',
            'order_inventory_consumptions',
            'order_promotions',
            'order_reward_redemptions',
            'order_status_histories',
            'payment_attempts',
            'payment_webhook_events',
            'carts',
            'cart_items',
            'cart_item_add_ons',
            'products',
            'product_variants',
            'product_categories',
            'product_tags',
            'product_flavours',
            'product_add_on',
            'product_favourites',
            'product_ratings',
            'add_ons',
            'add_on_recipe_lines',
            'recipes',
            'recipe_lines',
            'ingredients',
            'ingredient_categories',
            'ingredient_brands',
            'inventory_transactions',
            'inventory_refill_requests',
            'dining_sessions',
            'dining_round_drafts',
            'dining_round_draft_add_ons',
            'dining_session_promotions',
            'dining_service_requests',
            'cafe_tables',
            'cafe_operating_hours',
            'cafe_closures',
            'promotions',
            'loyalty_accounts',
            'loyalty_rewards',
            'loyalty_point_transactions',
            'campaigns',
            'campaign_impressions',
            'audience_segments',
            'cms_pages',
            'cms_faq_items',
            'website_settings',
            'home_sections',
            'home_section_products',
            'customer_delivery_addresses',
            'customer_referrals',
            'customer_rewards',
            'customer_behaviour_events',
            'customer_visitor_identities',
            'customer_notification_logs',
            'staff_notification_logs',
            'operational_notifications',
            'operational_notification_recipients',
            'personalisation_profiles',
            'commerce_attribution_events',
            'social_links',
            'menu_items',
            'menu_categories',
            'product_add_on_recipe_lines',
            'product_variant_add_on_recipe_lines',
            'product_category_product_flavour',
            'product_flavour_product',
            'product_product_tag',
            'promotion_product',
            'promotion_product_category',
            'promotion_user',
            'loyalty_reward_add_on',
            'loyalty_reward_product',
            'loyalty_reward_product_category',
        ];
    }

    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->string('currency', 3)->default('INR');
            $table->string('status', 32)->default('active')->index();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('outlets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'slug']);
        });

        $now = now();

        DB::table('tenants')->insert([
            'id' => 1,
            'name' => 'Sip The Soul',
            'slug' => 'sip-the-soul',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('outlets')->insert([
            'id' => 1,
            'tenant_id' => 1,
            'name' => 'Main',
            'slug' => 'main',
            'timezone' => 'Asia/Kolkata',
            'is_primary' => true,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($this->tenantTables() as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'tenant_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->unsignedBigInteger('tenant_id')->default(1)->index();
            });
        }

        foreach (['users', 'orders', 'cafe_tables', 'dining_sessions', 'inventory_transactions', 'inventory_refill_requests'] as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'outlet_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->unsignedBigInteger('outlet_id')->nullable()->index();
            });

            DB::table($table)->whereNull('outlet_id')->update(['outlet_id' => 1]);
        }

        $this->replaceUniqueIndex('website_settings', 'website_settings_key_unique', ['tenant_id', 'key']);
        $this->replaceUniqueIndex('cms_pages', 'cms_pages_key_unique', ['tenant_id', 'key']);
        $this->replaceUniqueIndex('orders', 'orders_order_number_unique', ['tenant_id', 'order_number']);
        $this->replaceUniqueIndex('orders', 'orders_order_date_daily_sequence_unique', ['tenant_id', 'order_date', 'daily_sequence']);

        Schema::create('outlet_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'outlet_id']);
        });

        if (Schema::hasTable('users')) {
            $userIds = DB::table('users')->pluck('id');
            foreach ($userIds as $userId) {
                DB::table('outlet_memberships')->insert([
                    'user_id' => $userId,
                    'outlet_id' => 1,
                    'is_primary' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        Schema::create('platform_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('role', 32)->default('agent')->index();
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('support_sla_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('channel', 32);
            $table->string('severity', 16);
            $table->unsignedInteger('first_response_minutes');
            $table->unsignedInteger('resolution_minutes');
            $table->boolean('ignores_business_hours')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'channel', 'severity']);
        });

        foreach (['customer', 'outlet', 'merchant'] as $channel) {
            DB::table('support_sla_policies')->insert([
                [
                    'tenant_id' => null,
                    'channel' => $channel,
                    'severity' => 's1',
                    'first_response_minutes' => 15,
                    'resolution_minutes' => 240,
                    'ignores_business_hours' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'tenant_id' => null,
                    'channel' => $channel,
                    'severity' => 's2',
                    'first_response_minutes' => 60,
                    'resolution_minutes' => 480,
                    'ignores_business_hours' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'tenant_id' => null,
                    'channel' => $channel,
                    'severity' => 's3',
                    'first_response_minutes' => 240,
                    'resolution_minutes' => 2880,
                    'ignores_business_hours' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'tenant_id' => null,
                    'channel' => $channel,
                    'severity' => 's4',
                    'first_response_minutes' => 1440,
                    'resolution_minutes' => 7200,
                    'ignores_business_hours' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 32)->index();
            $table->string('status', 32)->index();
            $table->string('severity', 16)->index();
            $table->string('category', 64)->nullable();
            $table->string('subject');
            $table->string('requester_type', 32);
            $table->unsignedBigInteger('requester_id');
            $table->unsignedBigInteger('assignee_id')->nullable()->index();
            $table->foreignId('sla_policy_id')->nullable()->constrained('support_sla_policies')->nullOnDelete();
            $table->timestamp('first_response_due_at')->nullable()->index();
            $table->timestamp('resolution_due_at')->nullable();
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('payment_attempt_id')->nullable()->index();
            $table->unsignedBigInteger('dining_session_id')->nullable()->index();
            $table->string('source', 32)->default('pwa');
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'first_response_due_at']);
        });

        Schema::create('support_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('author_type', 32);
            $table->unsignedBigInteger('author_id')->nullable();
            $table->string('visibility', 32)->default('public');
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('support_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('support_messages')->cascadeOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });

        Schema::create('support_kb_articles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('audience', 32)->default('customer');
            $table->string('slug');
            $table->string('title');
            $table->longText('body');
            $table->boolean('is_published')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_kb_articles');
        Schema::dropIfExists('support_attachments');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('support_sla_policies');
        Schema::dropIfExists('outlet_memberships');
        Schema::dropIfExists('platform_users');

        foreach (['users', 'orders', 'cafe_tables', 'dining_sessions', 'inventory_transactions', 'inventory_refill_requests'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'outlet_id')) {
                try {
                    Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                        $blueprint->dropIndex($table.'_outlet_id_index');
                    });
                } catch (Throwable) {
                }

                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->dropColumn('outlet_id');
                });
            }
        }

        foreach (['orders_tenant_id_order_number_unique', 'orders_tenant_id_order_date_daily_sequence_unique'] as $index) {
            try {
                Schema::table('orders', function (Blueprint $blueprint) use ($index): void {
                    $blueprint->dropUnique($index);
                });
            } catch (Throwable) {
            }
        }

        foreach (['website_settings_tenant_id_key_unique', 'cms_pages_tenant_id_key_unique'] as $pair) {
            [$table, $index] = match ($pair) {
                'website_settings_tenant_id_key_unique' => ['website_settings', $pair],
                default => ['cms_pages', $pair],
            };

            try {
                Schema::table($table, function (Blueprint $blueprint) use ($index): void {
                    $blueprint->dropUnique($index);
                });
            } catch (Throwable) {
            }
        }

        foreach ($this->tenantTables() as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'tenant_id')) {
                try {
                    Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                        $blueprint->dropIndex($table.'_tenant_id_index');
                    });
                } catch (Throwable) {
                }

                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->dropColumn('tenant_id');
                });
            }
        }

        Schema::dropIfExists('outlets');
        Schema::dropIfExists('tenants');
    }

    /**
     * @param  list<string>  $columns
     */
    private function replaceUniqueIndex(string $table, string $index, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($index): void {
                $blueprint->dropUnique($index);
            });
        } catch (Throwable) {
            // Index names differ between sqlite rebuilds and mysql.
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
            $blueprint->unique($columns);
        });
    }
};
