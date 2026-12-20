<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('group', 64)->index();
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('role', 32);
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'role', 'permission_id']);
        });

        Schema::create('custom_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('base_role', 32)->default('cashier');
            $table->timestamps();
            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('custom_role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('custom_role_id')->constrained('custom_roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['custom_role_id', 'permission_id']);
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->json('features');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tenant_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('status', 32)->default('active')->index();
            $table->string('billing_method', 32)->default('manual');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_entitlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('feature_key');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('limit_value')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'feature_key']);
        });

        Schema::create('till_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('open')->index();
            $table->decimal('opening_cash', 12, 2)->default(0);
            $table->decimal('closing_cash', 12, 2)->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('variance', 12, 2)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->text('close_notes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'outlet_id', 'status']);
        });

        Schema::create('registered_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->string('status', 32)->default('active')->index();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type', 64);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action');
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'action']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('platform_user_permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_user_id')->constrained('platform_users')->cascadeOnDelete();
            $table->string('permission_key');
            $table->timestamps();
            $table->unique(['platform_user_id', 'permission_key']);
        });

        Schema::create('support_kb_article_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_kb_article_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->longText('body');
            $table->foreignId('edited_by_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('custom_role_id')->nullable()->after('outlet_id')->constrained('custom_roles')->nullOnDelete();
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->string('kind', 16)->default('capture')->after('status');
            $table->string('idempotency_key', 191)->nullable()->after('kind');
            $table->foreignId('till_session_id')->nullable()->after('idempotency_key')->constrained('till_sessions')->nullOnDelete();
            $table->unsignedBigInteger('actor_id')->nullable()->after('till_session_id');
            $table->json('snapshot')->nullable()->after('meta');
            $table->index(['order_id', 'kind', 'status']);
            $table->unique(['idempotency_key'], 'payment_attempts_idempotency_uidx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('till_session_id')->nullable()->after('outlet_id')->constrained('till_sessions')->nullOnDelete();
            $table->decimal('captured_amount', 12, 2)->default(0)->after('total_amount');
            $table->decimal('refunded_amount', 12, 2)->default(0)->after('captured_amount');
        });

        $now = now();
        $permissionRows = [
            ['pos.access', 'Access cashier POS', 'pos'],
            ['pos.bill', 'Create POS bills', 'pos'],
            ['pos.tender', 'Record tenders', 'pos'],
            ['pos.split', 'Split tender', 'pos'],
            ['pos.void', 'Void POS tickets', 'pos'],
            ['till.open', 'Open till', 'till'],
            ['till.close', 'Close till', 'till'],
            ['orders.refund', 'Refund payments', 'finance'],
            ['orders.refund.approve', 'Approve refunds', 'finance'],
            ['reports.financial', 'Financial reports', 'reports'],
            ['reports.audit', 'Audit reports', 'reports'],
            ['devices.manage', 'Manage outlet devices', 'devices'],
            ['entitlements.manage', 'Manage entitlements', 'billing'],
            ['support.note.private', 'Private support notes', 'support'],
            ['support.assign', 'Assign support tickets', 'support'],
            ['support.escalate', 'Escalate support tickets', 'support'],
        ];

        foreach ($permissionRows as $row) {
            DB::table('permissions')->insert([
                'key' => $row[0],
                'name' => $row[1],
                'group' => $row[2],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('plans')->insert([
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'features' => json_encode(['pos' => true, 'split_tender' => true, 'refunds' => true, 'outlets' => 2]),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Growth',
                'slug' => 'growth',
                'features' => json_encode(['pos' => true, 'split_tender' => true, 'refunds' => true, 'outlets' => 10]),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $starterId = (int) DB::table('plans')->where('slug', 'starter')->value('id');
        $tenantIds = DB::table('tenants')->pluck('id');

        foreach ($tenantIds as $tenantId) {
            DB::table('tenant_subscriptions')->insert([
                'tenant_id' => $tenantId,
                'plan_id' => $starterId,
                'status' => 'active',
                'billing_method' => 'manual',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (['pos', 'split_tender', 'refunds', 'support'] as $feature) {
                DB::table('tenant_entitlements')->insert([
                    'tenant_id' => $tenantId,
                    'feature_key' => $feature,
                    'enabled' => true,
                    'limit_value' => $feature === 'pos' ? null : 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('till_session_id');
            $table->dropColumn(['captured_amount', 'refunded_amount']);
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropUnique('payment_attempts_idempotency_uidx');
            $table->dropIndex('payment_attempts_order_id_kind_status_index');
            $table->dropConstrainedForeignId('till_session_id');
            $table->dropColumn(['kind', 'idempotency_key', 'actor_id', 'snapshot']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('custom_role_id');
        });

        Schema::dropIfExists('support_kb_article_revisions');
        Schema::dropIfExists('platform_user_permissions');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('registered_devices');
        Schema::dropIfExists('till_sessions');
        Schema::dropIfExists('tenant_entitlements');
        Schema::dropIfExists('tenant_subscriptions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('custom_role_permissions');
        Schema::dropIfExists('custom_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
    }
};
