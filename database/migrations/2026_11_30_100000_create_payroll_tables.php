<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Monthly payroll: a run per month, with a line per employee. Directors add
     * the amount for each person and may include people from outside the
     * company. PAYE is computed on the Eswatini schedule.
     */
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('reference')->unique();
            $table->date('period_month');
            $table->string('status')->default('Draft');
            $table->text('notes')->nullable();
            $table->foreignId('prepared_by')->nullable();
            $table->timestamp('finalised_at')->nullable();
            $table->decimal('gross_total', 15, 2)->default(0);
            $table->decimal('enpf_total', 15, 2)->default(0);
            $table->decimal('paye_total', 15, 2)->default(0);
            $table->decimal('deductions_total', 15, 2)->default(0);
            $table->decimal('net_total', 15, 2)->default(0);
            $table->timestamps();

            $table->foreign('prepared_by', 'fk_payroll_runs_prepared_by')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('payroll_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_run_id');
            $table->foreignId('user_id')->nullable();
            $table->string('employee_name');
            $table->string('job_title')->nullable();
            $table->boolean('is_external')->default(false);
            $table->decimal('gross', 15, 2)->default(0);
            $table->decimal('enpf', 15, 2)->default(0);
            $table->decimal('taxable', 15, 2)->default(0);
            $table->decimal('paye', 15, 2)->default(0);
            $table->decimal('other_deductions', 15, 2)->default(0);
            $table->decimal('net', 15, 2)->default(0);
            $table->string('notes')->nullable();
            $table->unsignedSmallInteger('position')->default(1);
            $table->timestamps();

            $table->foreign('payroll_run_id', 'fk_payroll_lines_run')
                ->references('id')->on('payroll_runs')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_payroll_lines_user')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_lines');
        Schema::dropIfExists('payroll_runs');
    }
};
