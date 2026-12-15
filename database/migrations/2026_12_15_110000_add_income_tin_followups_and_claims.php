<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Project income (agreed value, segment splits, paid to date), TIN numbers
     * on clients and ledger parties, task follow-ups and submission statuses,
     * and staff expense claims.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->decimal('contract_value', 14, 2)->nullable()->after('status');
        });

        Schema::create('project_income_segments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->string('label');
            $table->decimal('percentage', 5, 2)->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->date('due_date')->nullable();
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->date('paid_on')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->foreign('project_id', 'fk_income_segment_project')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::table('clients', function (Blueprint $table): void {
            $table->string('tin_number', 40)->nullable()->after('vat_number');
        });

        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->string('tin_number', 40)->nullable()->after('reference');
        });

        Schema::table('crm_tasks', function (Blueprint $table): void {
            $table->date('follow_up_date')->nullable()->after('due_date');
            $table->string('follow_up_note', 255)->nullable()->after('follow_up_date');
            $table->string('submission_status', 30)->nullable()->after('follow_up_note');
        });

        Schema::create('claims', function (Blueprint $table): void {
            $table->id();
            $table->string('claim_number', 40)->unique();
            $table->foreignId('user_id');
            $table->foreignId('department_id')->nullable();
            $table->string('title');
            $table->string('category', 60)->default('General');
            $table->text('description')->nullable();
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('status', 20)->default('Submitted');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'fk_claim_user')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('department_id', 'fk_claim_department')->references('id')->on('departments')->nullOnDelete();
            $table->foreign('decided_by', 'fk_claim_decider')->references('id')->on('users')->nullOnDelete();
            $table->index(['status', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claims');
        Schema::table('crm_tasks', function (Blueprint $table): void {
            $table->dropColumn(['follow_up_date', 'follow_up_note', 'submission_status']);
        });
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropColumn('tin_number');
        });
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn('tin_number');
        });
        Schema::dropIfExists('project_income_segments');
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('contract_value');
        });
    }
};
