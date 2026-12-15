<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Track record: whether a submitted tender was won or lost, and when the
     * decision came through.
     */
    public function up(): void
    {
        Schema::table('tender_proposals', function (Blueprint $table): void {
            $table->string('outcome', 10)->nullable()->after('status');
            $table->date('outcome_date')->nullable()->after('outcome');
            $table->index('outcome');
        });
    }

    public function down(): void
    {
        Schema::table('tender_proposals', function (Blueprint $table): void {
            $table->dropIndex(['outcome']);
            $table->dropColumn(['outcome', 'outcome_date']);
        });
    }
};
