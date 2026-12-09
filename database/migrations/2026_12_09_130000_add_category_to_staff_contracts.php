<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_contracts', function (Blueprint $table): void {
            $table->string('category', 40)->default('Full Time Employee')->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('staff_contracts', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }
};
