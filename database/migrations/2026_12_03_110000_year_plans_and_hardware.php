<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('year_plans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->string('category', 40);
            $table->string('title');
            $table->text('details')->nullable();
            $table->string('owner')->nullable();
            $table->string('status', 30)->default('Planned');
            $table->date('target_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();

            $table->foreign('created_by', 'fk_year_plans_user')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('hardware_items', function (Blueprint $table): void {
            $table->id();
            $table->string('asset_tag')->unique();
            $table->string('type', 40)->default('Computer');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->foreignId('department_id')->nullable();
            $table->foreignId('assigned_to')->nullable();
            $table->string('condition', 30)->default('Working');
            $table->string('status', 30)->default('In use');
            $table->date('purchase_date')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->foreignId('checked_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('department_id', 'fk_hardware_department')
                ->references('id')->on('departments')->nullOnDelete();
            $table->foreign('assigned_to', 'fk_hardware_user')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('checked_by', 'fk_hardware_checked_by')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('tender_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tender_proposal_id');
            $table->foreignId('user_id');
            $table->foreignId('shared_by')->nullable();
            $table->timestamp('shared_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['tender_proposal_id', 'user_id'], 'uq_tender_share');
            $table->foreign('tender_proposal_id', 'fk_tender_shares_tender')
                ->references('id')->on('tender_proposals')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_tender_shares_user')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('shared_by', 'fk_tender_shares_shared_by')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_shares');
        Schema::dropIfExists('hardware_items');
        Schema::dropIfExists('year_plans');
    }
};
