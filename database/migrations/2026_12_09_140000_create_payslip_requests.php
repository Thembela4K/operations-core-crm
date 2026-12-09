<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An employee asks for a payslip for a payroll month; the business approves
     * it, and only then is the slip printable.
     */
    public function up(): void
    {
        Schema::create('payslip_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('payroll_run_id');
            $table->string('status', 20)->default('Requested');
            $table->foreignId('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->text('employee_note')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'payroll_run_id'], 'uq_payslip_request');
            $table->foreign('user_id', 'fk_payslip_user')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('payroll_run_id', 'fk_payslip_run')->references('id')->on('payroll_runs')->cascadeOnDelete();
            $table->foreign('decided_by', 'fk_payslip_decider')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslip_requests');
    }
};
