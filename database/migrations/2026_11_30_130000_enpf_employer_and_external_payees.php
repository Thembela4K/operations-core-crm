<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table): void {
            $table->decimal('employer_enpf', 15, 2)->default(0)->after('enpf');
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->decimal('employer_enpf_total', 15, 2)->default(0)->after('enpf_total');
        });

        Schema::create('external_payees', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('position')->nullable();
            $table->decimal('default_gross', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_payees');

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropColumn('employer_enpf_total');
        });

        Schema::table('payroll_lines', function (Blueprint $table): void {
            $table->dropColumn('employer_enpf');
        });
    }
};
