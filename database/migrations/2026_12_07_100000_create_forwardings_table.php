<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Month-end documents forwarded to the Managing Director: debtors and
     * creditors, payroll, and expenses.
     */
    public function up(): void
    {
        Schema::create('forwardings', function (Blueprint $table): void {
            $table->id();
            $table->string('forwardable_type');
            $table->unsignedBigInteger('forwardable_id');
            $table->string('kind', 40);
            $table->string('label')->nullable();
            $table->foreignId('forwarded_by')->nullable();
            $table->timestamp('forwarded_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['forwardable_type', 'forwardable_id'], 'idx_forwardable');
            $table->foreign('forwarded_by', 'fk_forwardings_user')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forwardings');
    }
};
