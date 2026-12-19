<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table): void {
            $table->boolean('is_commissary')->default(false)->after('is_active');
        });

        Schema::table('inventory_transactions', function (Blueprint $table): void {
            $table->string('idempotency_key', 191)->nullable()->after('notes');
            $table->decimal('unit_cost', 14, 4)->nullable()->after('idempotency_key');
            $table->decimal('total_cost', 14, 4)->nullable()->after('unit_cost');
            $table->unsignedBigInteger('lot_id')->nullable()->after('total_cost');
            $table->unique('idempotency_key', 'inventory_txn_idempotency_uidx');
        });

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('gstin', 32)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('supplier_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_sku')->nullable();
            $table->string('purchase_unit', 20);
            $table->decimal('conversion_to_base', 14, 6)->default(1);
            $table->decimal('list_price', 12, 4)->default(0);
            $table->unsignedInteger('lead_time_days')->default(1);
            $table->timestamps();
            $table->unique(['supplier_id', 'ingredient_id']);
        });

        Schema::create('ingredient_uom_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->string('from_unit', 20);
            $table->string('to_unit', 20);
            $table->decimal('factor', 14, 6);
            $table->timestamps();
            $table->unique(['ingredient_id', 'from_unit', 'to_unit'], 'ingredient_uom_unique');
        });

        Schema::create('purchase_requisitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('number');
            $table->string('status', 32)->default('draft')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
        });

        Schema::create('purchase_requisition_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_requisition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 20);
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_requisition_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number');
            $table->string('status', 32)->default('open')->index();
            $table->string('idempotency_key', 191)->nullable()->unique();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity_ordered', 12, 3);
            $table->decimal('quantity_received', 12, 3)->default(0);
            $table->string('unit', 20);
            $table->decimal('unit_cost', 12, 4);
            $table->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->string('number');
            $table->string('idempotency_key', 191)->nullable()->unique();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at');
            $table->timestamps();
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 20);
            $table->string('lot_code')->nullable();
            $table->date('expires_on')->nullable();
            $table->decimal('unit_cost', 12, 4);
            $table->timestamps();
        });

        Schema::create('inventory_outlet_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 3)->default(0);
            $table->timestamps();
            $table->unique(['outlet_id', 'ingredient_id']);
        });

        Schema::create('inventory_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->string('lot_code');
            $table->date('expires_on')->nullable();
            $table->decimal('received_base_qty', 12, 3);
            $table->decimal('remaining_base_qty', 12, 3);
            $table->decimal('unit_cost', 12, 4);
            $table->string('status', 32)->default('available')->index();
            $table->timestamps();
            $table->index(['ingredient_id', 'expires_on', 'id']);
        });

        Schema::create('purchase_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goods_receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('status', 32)->default('open')->index();
            $table->string('idempotency_key', 191)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('vendor_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number');
            $table->decimal('amount', 12, 2);
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_outlet_id')->constrained('outlets')->cascadeOnDelete();
            $table->foreignId('to_outlet_id')->constrained('outlets')->cascadeOnDelete();
            $table->string('number');
            $table->string('status', 32)->default('draft')->index();
            $table->string('idempotency_key', 191)->nullable()->unique();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfer_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 20);
            $table->decimal('quantity_received', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('recipe_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(1);
            $table->string('name');
            $table->foreignId('output_ingredient_id')->nullable()->constrained('ingredients')->nullOnDelete();
            $table->decimal('expected_yield', 12, 3)->nullable();
            $table->string('yield_unit', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('production_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipe_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recipe_stage_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number');
            $table->string('status', 32)->default('completed');
            $table->decimal('planned_yield', 12, 3)->nullable();
            $table->decimal('actual_yield', 12, 3)->nullable();
            $table->string('yield_unit', 20)->nullable();
            $table->decimal('theoretical_cost', 14, 4)->default(0);
            $table->decimal('actual_cost', 14, 4)->default(0);
            $table->string('idempotency_key', 191)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('production_batch_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 16);
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 20);
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('stocktakes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('number');
            $table->string('status', 32)->default('open');
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stocktake_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stocktake_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->decimal('system_qty', 12, 3);
            $table->decimal('counted_qty', 12, 3);
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktake_lines');
        Schema::dropIfExists('stocktakes');
        Schema::dropIfExists('production_batch_lines');
        Schema::dropIfExists('production_batches');
        Schema::dropIfExists('recipe_stages');
        Schema::dropIfExists('stock_transfer_lines');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('vendor_credit_notes');
        Schema::dropIfExists('purchase_invoices');
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('inventory_lots');
        Schema::dropIfExists('inventory_outlet_balances');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('purchase_requisition_lines');
        Schema::dropIfExists('purchase_requisitions');
        Schema::dropIfExists('ingredient_uom_conversions');
        Schema::dropIfExists('supplier_items');
        Schema::dropIfExists('suppliers');

        Schema::table('inventory_transactions', function (Blueprint $table): void {
            $table->dropUnique('inventory_txn_idempotency_uidx');
            $table->dropColumn(['idempotency_key', 'unit_cost', 'total_cost', 'lot_id']);
        });

        Schema::table('outlets', function (Blueprint $table): void {
            $table->dropColumn('is_commissary');
        });
    }
};
