<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A prepared payroll now waits for the Managing Director's approval, and
     * payslips are created when that approval lands.
     */
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->string('status', 30)->default('Draft')->change();
            $table->foreignId('approved_by')->nullable()->after('finalised_at');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->timestamp('approval_requested_at')->nullable()->after('approved_at');

            $table->foreign('approved_by', 'fk_payroll_approver')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropForeign('fk_payroll_approver');
            $table->dropColumn(['approved_by', 'approved_at', 'approval_requested_at']);
        });
    }
};
