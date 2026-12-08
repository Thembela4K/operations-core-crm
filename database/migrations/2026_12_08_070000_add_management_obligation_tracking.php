<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_notifications', function (Blueprint $table): void {
            $table->string('dedupe_key', 100)->nullable()->unique();
        });

        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->decimal('confirmed_paid', 15, 2)->nullable();
        });

        Schema::create('payroll_obligations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->date('due_on')->nullable();
            $table->date('settled_on')->nullable();
            $table->string('settlement_reference', 120)->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_obligations');
        Schema::table('ledger_entries', fn (Blueprint $table) => $table->dropColumn('confirmed_paid'));
        Schema::table('crm_notifications', function (Blueprint $table): void {
            $table->dropUnique(['dedupe_key']);
            $table->dropColumn('dedupe_key');
        });
    }
};
