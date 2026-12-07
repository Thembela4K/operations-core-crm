<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('deduction_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('basis', 30)->default('percent_gross'); // percent_gross | fixed
            $table->decimal('value', 12, 4)->default(0);
            $table->string('applies_to', 20)->default('all'); // all | department | employee
            $table->foreignId('department_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('department_id', 'fk_deduction_department')->references('id')->on('departments')->nullOnDelete();
            $table->foreign('user_id', 'fk_deduction_user')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deduction_rules');
        Schema::dropIfExists('payroll_settings');
    }
};
