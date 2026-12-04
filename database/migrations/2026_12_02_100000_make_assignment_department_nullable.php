<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A company-wide user (the business admin) has no department, so a meeting
     * or assignment they create for themselves cannot carry one.
     */
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('department_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('department_id')->nullable(false)->change();
        });
    }
};
