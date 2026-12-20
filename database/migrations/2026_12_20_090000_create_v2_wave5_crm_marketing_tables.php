<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->string('tier', 32)->default('bronze')->after('version');
        });

        Schema::table('promotions', function (Blueprint $table): void {
            $table->string('mechanic', 32)->default('standard')->after('discount_type');
        });

        Schema::create('customer_crm_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->date('birthday')->nullable();
            $table->date('anniversary_on')->nullable();
            $table->unsignedInteger('rfm_recency_days')->nullable();
            $table->unsignedInteger('rfm_frequency')->default(0);
            $table->decimal('rfm_monetary', 12, 2)->default('0.00');
            $table->string('rfm_segment', 32)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'customer_id']);
        });

        Schema::create('customer_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 32);
            $table->boolean('granted')->default(false);
            $table->timestamp('recorded_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'customer_id', 'channel'], 'customer_consents_unique');
        });

        Schema::create('store_credit_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 32)->default('store_credit');
            $table->decimal('balance', 12, 2)->default('0.00');
            $table->timestamps();
            $table->unique(['tenant_id', 'customer_id', 'kind']);
        });

        Schema::create('store_credit_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_credit_account_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->decimal('amount', 12, 2);
            $table->string('idempotency_key', 80)->nullable();
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'store_credit_txn_idempotency_uidx');
        });

        Schema::create('gift_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64)->unique();
            $table->decimal('balance', 12, 2);
            $table->string('status', 32)->default('active');
            $table->foreignId('issued_to_customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->string('last_redemption_key', 80)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('visit_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('nps')->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('support_ticket_id')->nullable()->constrained('support_tickets')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 64);
            $table->string('channel', 32)->default('simulated');
            $table->string('status', 32)->default('simulated');
            $table->string('idempotency_key', 80);
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'idempotency_key'], 'marketing_dispatch_idempotency_uidx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_dispatches');
        Schema::dropIfExists('visit_feedback');
        Schema::dropIfExists('gift_cards');
        Schema::dropIfExists('store_credit_transactions');
        Schema::dropIfExists('store_credit_accounts');
        Schema::dropIfExists('customer_consents');
        Schema::dropIfExists('customer_crm_profiles');

        Schema::table('promotions', function (Blueprint $table): void {
            $table->dropColumn('mechanic');
        });

        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->dropColumn('tier');
        });
    }
};
