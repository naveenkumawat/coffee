<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 80);
            $table->timestamps();
            $table->unique(['tenant_id', 'slug']);
        });

        Schema::table('outlets', function (Blueprint $table): void {
            $table->foreignId('brand_id')->nullable()->after('tenant_id')->constrained('brands')->nullOnDelete();
        });

        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->timestamp('trial_ends_at')->nullable()->after('ends_at');
            $table->timestamp('renewed_at')->nullable()->after('trial_ends_at');
        });

        Schema::create('config_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('key', 80);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'outlet_id', 'key'], 'config_settings_scope_uidx');
        });

        Schema::create('tenant_billing_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->decimal('amount', 12, 2)->default('0.00');
            $table->string('idempotency_key', 80);
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'tenant_billing_events_uidx');
        });

        Schema::create('tenant_access_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('actor_type', 120);
            $table->unsignedBigInteger('actor_id');
            $table->string('reason', 255);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32)->default('snapshot');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('saved_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('metric', 64);
            $table->json('filters')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_health_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('tenant_count')->default(0);
            $table->unsignedInteger('open_tickets')->default(0);
            $table->unsignedInteger('failed_jobs')->default(0);
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_health_snapshots');
        Schema::dropIfExists('saved_reports');
        Schema::dropIfExists('tenant_exports');
        Schema::dropIfExists('tenant_access_grants');
        Schema::dropIfExists('tenant_billing_events');
        Schema::dropIfExists('config_settings');

        Schema::table('outlets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('brand_id');
        });

        Schema::dropIfExists('brands');

        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['trial_ends_at', 'renewed_at']);
        });
    }
};
