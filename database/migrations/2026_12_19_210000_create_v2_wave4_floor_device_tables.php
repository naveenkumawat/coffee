<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_areas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('cafe_tables', function (Blueprint $table): void {
            $table->foreignId('dining_area_id')->nullable()->after('id')->constrained('dining_areas')->nullOnDelete();
            $table->unsignedTinyInteger('seats')->nullable();
            $table->unsignedSmallInteger('pos_x')->nullable();
            $table->unsignedSmallInteger('pos_y')->nullable();
        });

        Schema::table('registered_devices', function (Blueprint $table): void {
            $table->string('kind', 32)->default('pos')->after('name');
            $table->string('station', 32)->nullable()->after('kind');
            $table->timestamp('heartbeat_at')->nullable()->after('last_seen_at');
        });

        Schema::table('order_preparations', function (Blueprint $table): void {
            $table->unsignedTinyInteger('priority')->default(0);
            $table->timestamp('bumped_at')->nullable();
            $table->timestamp('recalled_at')->nullable();
            $table->timestamp('delayed_alert_at')->nullable();
        });

        Schema::create('table_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cafe_table_id')->constrained()->cascadeOnDelete();
            $table->string('guest_name');
            $table->string('guest_phone', 32)->nullable();
            $table->unsignedTinyInteger('covers')->default(2);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 32)->default('booked')->index();
            $table->timestamps();
            $table->index(['cafe_table_id', 'starts_at', 'ends_at']);
        });

        Schema::create('waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('party_name');
            $table->unsignedTinyInteger('covers')->default(2);
            $table->string('status', 32)->default('waiting')->index();
            $table->timestamp('queued_at');
            $table->timestamp('seated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('print_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('registered_devices')->nullOnDelete();
            $table->string('kind', 32);
            $table->string('status', 32)->default('queued')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('idempotency_key', 80)->nullable();
            $table->unsignedBigInteger('reprint_of_id')->nullable();
            $table->json('payload')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'print_jobs_tenant_idempotency_uidx');
        });

        Schema::create('kiosk_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_id')->constrained('registered_devices')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->json('cart')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kiosk_sessions');
        Schema::dropIfExists('print_jobs');
        Schema::dropIfExists('waitlist_entries');
        Schema::dropIfExists('table_reservations');

        Schema::table('order_preparations', function (Blueprint $table): void {
            $table->dropColumn(['priority', 'bumped_at', 'recalled_at', 'delayed_alert_at']);
        });

        Schema::table('registered_devices', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'station', 'heartbeat_at']);
        });

        Schema::table('cafe_tables', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('dining_area_id');
            $table->dropColumn(['seats', 'pos_x', 'pos_y']);
        });

        Schema::dropIfExists('dining_areas');
    }
};
