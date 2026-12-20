<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edge_nodes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('status', 24)->default('online');
            $table->unsignedInteger('max_offline_hours')->default(120);
            $table->unsignedInteger('next_seq')->default(1);
            $table->timestamp('disconnected_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'outlet_id']);
        });

        Schema::create('edge_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registered_device_id')->constrained('registered_devices')->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('token_hash', 64);
            $table->json('permissions')->nullable();
            $table->timestamp('permission_expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_authorized_at')->nullable();
            $table->timestamps();
            $table->unique(['edge_node_id', 'registered_device_id']);
        });

        Schema::create('edge_catalog_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_node_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->json('payload');
            $table->timestamps();
        });

        Schema::create('edge_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_device_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('event_id')->unique();
            $table->uuid('depends_on')->nullable();
            $table->unsignedInteger('seq');
            $table->string('type', 40);
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at');
            $table->string('status', 24)->default('pending');
            $table->timestamps();
            $table->unique(['edge_node_id', 'seq']);
        });

        Schema::create('edge_outbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_event_id')->constrained('edge_events')->cascadeOnDelete();
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
            $table->unique('edge_event_id');
        });

        Schema::create('edge_inbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_node_id')->constrained()->cascadeOnDelete();
            $table->uuid('message_id')->unique();
            $table->string('kind', 40);
            $table->json('payload')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        Schema::create('edge_stock_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_event_id')->constrained('edge_events')->cascadeOnDelete();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedInteger('quantity');
            $table->string('consume_key', 80);
            $table->string('status', 24)->default('reserved');
            $table->timestamps();
            $table->unique('consume_key');
        });

        Schema::create('edge_invoice_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_node_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique('edge_node_id');
        });

        Schema::create('edge_sync_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edge_node_id')->constrained()->cascadeOnDelete();
            $table->uuid('event_id')->unique();
            $table->string('result', 24);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload')->nullable();
            $table->timestamp('applied_at');
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->uuid('client_event_id')->nullable()->unique()->after('order_number');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_client_event_id_unique');
            $table->dropColumn('client_event_id');
        });

        Schema::dropIfExists('edge_sync_receipts');
        Schema::dropIfExists('edge_invoice_sequences');
        Schema::dropIfExists('edge_stock_allocations');
        Schema::dropIfExists('edge_inbox');
        Schema::dropIfExists('edge_outbox');
        Schema::dropIfExists('edge_events');
        Schema::dropIfExists('edge_catalog_snapshots');
        Schema::dropIfExists('edge_devices');
        Schema::dropIfExists('edge_nodes');
    }
};
