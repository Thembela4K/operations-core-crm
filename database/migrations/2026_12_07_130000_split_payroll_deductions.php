<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table): void {
            // NULL identifies older lines whose manual and automatic totals were not separately saved.
            $table->decimal('manual_deductions', 12, 2)->nullable();
            $table->json('automatic_deductions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table): void {
            $table->dropColumn(['manual_deductions', 'automatic_deductions']);
        });
    }
};
