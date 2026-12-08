<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_items', function (Blueprint $table): void {
            $table->string('code', 30)->nullable()->after('name');
            $table->unique('code', 'uq_catalog_code');
        });

        Schema::create('invoice_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id');
            $table->string('kind', 30)->default('due'); // due | overdue
            $table->timestamp('sent_at')->nullable();
            $table->string('recipient')->nullable();
            $table->timestamps();

            $table->unique(['invoice_id', 'kind'], 'uq_invoice_reminder');
            $table->foreign('invoice_id', 'fk_invoice_reminders_invoice')->references('id')->on('invoices')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_reminders');
        Schema::table('catalog_items', function (Blueprint $table): void {
            $table->dropUnique('uq_catalog_code');
            $table->dropColumn('code');
        });
    }
};
