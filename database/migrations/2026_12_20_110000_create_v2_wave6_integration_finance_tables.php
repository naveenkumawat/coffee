<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gift_card_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('idempotency_key', 80);
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'gift_card_redemption_idempotency_uidx');
        });

        Schema::create('integration_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 64);
            $table->string('kind', 32);
            $table->string('status', 32)->default('inactive');
            $table->text('secret')->nullable();
            $table->json('config')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_health', 32)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'provider', 'kind']);
        });

        Schema::create('integration_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('integration_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 64);
            $table->string('status', 32)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('idempotency_key', 80);
            $table->json('payload')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'integration_jobs_idempotency_uidx');
        });

        Schema::create('combo_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('combo_product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('component_product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();
            $table->unique(['tenant_id', 'combo_product_id', 'component_product_id'], 'combo_components_uidx');
        });

        Schema::create('channel_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 64);
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->boolean('is_available')->default(true);
            $table->json('weekdays')->nullable();
            $table->time('daily_starts_at')->nullable();
            $table->time('daily_ends_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'outlet_id', 'channel', 'product_id'], 'channel_listings_uidx');
        });

        Schema::create('catalog_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'version']);
        });

        Schema::create('catalog_pushes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32);
            $table->text('conflict_note')->nullable();
            $table->timestamps();
        });

        Schema::create('aggregator_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('partner', 64);
            $table->string('partner_order_id', 80);
            $table->string('status', 32)->default('received');
            $table->decimal('payout_amount', 12, 2)->default('0.00');
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'partner', 'partner_order_id'], 'aggregator_orders_partner_uidx');
        });

        Schema::create('settlement_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('source', 64);
            $table->string('batch_ref', 80);
            $table->decimal('reported_total', 12, 2);
            $table->decimal('matched_total', 12, 2)->default('0.00');
            $table->string('status', 32)->default('open');
            $table->timestamps();
            $table->unique(['tenant_id', 'source', 'batch_ref']);
        });

        Schema::create('settlement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('settlement_batch_id')->constrained()->cascadeOnDelete();
            $table->string('reference_type', 64);
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('fee_amount', 12, 2)->default('0.00');
            $table->string('status', 32)->default('matched');
            $table->timestamps();
        });

        Schema::create('gl_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->string('type', 32);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('memo', 255);
            $table->string('idempotency_key', 80);
            $table->timestamp('posted_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'journal_entries_idempotency_uidx');
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gl_account_id')->constrained('gl_accounts')->cascadeOnDelete();
            $table->decimal('debit', 12, 2)->default('0.00');
            $table->decimal('credit', 12, 2)->default('0.00');
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vendor', 120);
            $table->decimal('amount', 12, 2);
            $table->string('category', 64)->default('opex');
            $table->timestamps();
        });

        Schema::create('accounting_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('adapter', 32);
            $table->string('status', 32)->default('simulated');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('gst_einvoice_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32)->default('simulated_pending');
            $table->string('irn', 64)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id']);
        });

        Schema::create('messaging_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 32);
            $table->string('status', 32)->default('simulated');
            $table->string('idempotency_key', 80);
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'messaging_dispatches_idempotency_uidx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messaging_dispatches');
        Schema::dropIfExists('gst_einvoice_documents');
        Schema::dropIfExists('accounting_exports');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('gl_accounts');
        Schema::dropIfExists('settlement_lines');
        Schema::dropIfExists('settlement_batches');
        Schema::dropIfExists('aggregator_orders');
        Schema::dropIfExists('catalog_pushes');
        Schema::dropIfExists('catalog_versions');
        Schema::dropIfExists('channel_listings');
        Schema::dropIfExists('combo_components');
        Schema::dropIfExists('integration_jobs');
        Schema::dropIfExists('integration_connections');
        Schema::dropIfExists('gift_card_redemptions');
    }
};
