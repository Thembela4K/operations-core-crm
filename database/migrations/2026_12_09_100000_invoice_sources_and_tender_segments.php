<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An invoice always comes from somewhere: a quotation, a job card, a tender
     * milestone, or entered by hand.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('source_type', 30)->default('custom')->after('job_card_id');
            $table->foreignId('tender_proposal_id')->nullable()->after('source_type');
            $table->decimal('segment_percentage', 5, 2)->nullable()->after('tender_proposal_id');
            $table->string('segment_label')->nullable()->after('segment_percentage');

            $table->foreign('tender_proposal_id', 'fk_invoices_tender')
                ->references('id')->on('tender_proposals')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign('fk_invoices_tender');
            $table->dropColumn(['source_type', 'tender_proposal_id', 'segment_percentage', 'segment_label']);
        });
    }
};
