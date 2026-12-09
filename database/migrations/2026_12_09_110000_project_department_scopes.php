<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A project can be quoted in parts: one scope per department, each producing
     * its own sales quotation.
     */
    public function up(): void
    {
        Schema::create('project_scopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('department_id');
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->date('due_date')->nullable();
            $table->foreignId('sales_quotation_id')->nullable();
            $table->string('status', 30)->default('Pending');
            $table->foreignId('created_by')->nullable();
            $table->timestamps();

            $table->foreign('project_id', 'fk_scope_project')->references('id')->on('projects')->cascadeOnDelete();
            $table->foreign('department_id', 'fk_scope_department')->references('id')->on('departments')->cascadeOnDelete();
            $table->foreign('sales_quotation_id', 'fk_scope_quotation')->references('id')->on('sales_quotations')->nullOnDelete();
            $table->foreign('created_by', 'fk_scope_user')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_scopes');
    }
};
