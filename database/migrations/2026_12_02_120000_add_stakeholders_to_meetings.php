<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stakeholders are outside parties — companies, ministries, organisations —
     * so they are stored as free text rather than employee records.
     */
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table): void {
            $table->text('stakeholders')->nullable()->after('agenda');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table): void {
            $table->dropColumn('stakeholders');
        });
    }
};
