<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table): void {
            $table->string('bank_name')->nullable()->after('vat_number');
            $table->string('bank_account_name')->nullable()->after('bank_name');
            $table->string('bank_account_number')->nullable()->after('bank_account_name');
            $table->string('bank_branch')->nullable()->after('bank_account_number');
            $table->string('bank_branch_code')->nullable()->after('bank_branch');
        });

        Schema::table('requisitions', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('department_id');
            $table->string('supplier_name')->nullable()->after('addressed_to');
            $table->string('supplier_contact')->nullable()->after('supplier_name');
            $table->text('supplier_bank_details')->nullable()->after('supplier_contact');

            $table->foreign('project_id', 'fk_requisitions_project')
                ->references('id')->on('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('requisitions', function (Blueprint $table): void {
            $table->dropForeign('fk_requisitions_project');
            $table->dropColumn(['project_id', 'supplier_name', 'supplier_contact', 'supplier_bank_details']);
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->dropColumn(['bank_name', 'bank_account_name', 'bank_account_number', 'bank_branch', 'bank_branch_code']);
        });
    }
};
