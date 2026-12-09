<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Employment contracts: when someone started, when the contract runs out,
     * and what the job covers.
     */
    public function up(): void
    {
        Schema::create('staff_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->date('started_on');
            $table->date('ends_on')->nullable();
            $table->text('job_description')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ends_on']);
            $table->foreign('user_id', 'fk_contract_user')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('created_by', 'fk_contract_author')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_contracts');
    }
};
