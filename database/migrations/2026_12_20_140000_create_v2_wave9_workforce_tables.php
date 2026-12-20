<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('hr_employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hr_department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
            $table->string('employee_number', 32);
            $table->decimal('hourly_rate', 12, 2)->default('0.00');
            $table->decimal('leave_balance', 8, 2)->default('0.00');
            $table->json('profile')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'employee_number']);
            $table->unique(['tenant_id', 'user_id']);
        });

        Schema::create('hr_shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('hr_employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 24)->default('scheduled');
            $table->timestamps();
        });

        Schema::create('hr_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('hr_employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('hr_shift_id')->nullable()->constrained('hr_shifts')->nullOnDelete();
            $table->timestamp('clock_in_at')->nullable();
            $table->timestamp('clock_out_at')->nullable();
            $table->unsignedInteger('break_minutes')->default(0);
            $table->string('status', 24)->default('open');
            $table->json('correction')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hr_employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('days', 8, 2);
            $table->string('status', 24)->default('pending');
            $table->string('reason', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('hr_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('observed_on');
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['tenant_id', 'observed_on']);
        });

        Schema::create('hr_payroll_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('key', 80);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'key']);
        });

        Schema::create('hr_payroll_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 24)->default('open');
            $table->timestamps();
        });

        Schema::create('hr_payslips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hr_payroll_period_id')->constrained('hr_payroll_periods')->cascadeOnDelete();
            $table->foreignId('hr_employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->json('snapshot');
            $table->decimal('gross', 12, 2);
            $table->decimal('net', 12, 2);
            $table->string('status', 24)->default('draft');
            $table->string('payment_status', 24)->default('unpaid');
            $table->string('idempotency_key', 80);
            $table->timestamps();
            $table->unique('idempotency_key');
            $table->unique(['hr_payroll_period_id', 'hr_employee_id']);
        });

        Schema::create('hr_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hr_employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->decimal('amount', 12, 2);
            $table->string('status', 24)->default('pending');
            $table->string('memo', 255)->nullable();
            $table->string('idempotency_key', 80);
            $table->timestamps();
            $table->unique('idempotency_key');
        });

        Schema::create('hr_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('cadence', 24)->default('daily');
            $table->timestamps();
        });

        Schema::create('hr_task_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hr_task_id')->constrained('hr_tasks')->cascadeOnDelete();
            $table->string('label', 160);
            $table->boolean('done')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_task_items');
        Schema::dropIfExists('hr_tasks');
        Schema::dropIfExists('hr_expenses');
        Schema::dropIfExists('hr_payslips');
        Schema::dropIfExists('hr_payroll_periods');
        Schema::dropIfExists('hr_payroll_rules');
        Schema::dropIfExists('hr_holidays');
        Schema::dropIfExists('hr_leave_requests');
        Schema::dropIfExists('hr_attendances');
        Schema::dropIfExists('hr_shifts');
        Schema::dropIfExists('hr_employees');
        Schema::dropIfExists('hr_departments');
    }
};
