<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('expenses')
            ->whereNotNull('requisition_id')
            ->select('requisition_id')
            ->groupBy('requisition_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicates) {
            throw new \RuntimeException('Existing requisitions have multiple linked expenses. Reconcile those records before requiring one expense per requisition.');
        }

        Schema::table('expenses', function (Blueprint $table): void {
            $table->unique('requisition_id', 'expenses_requisition_once_unique');
        });
    }

    public function down(): void
    {
        // InnoDB may replace its implicit foreign-key index with our unique
        // one. Restore an index for that key before removing uniqueness.
        if (DB::connection()->getDriverName() === 'mysql' && ! collect(Schema::getIndexes('expenses'))
            ->contains(fn (array $index): bool => $index['name'] !== 'expenses_requisition_once_unique'
                && ($index['columns'][0] ?? null) === 'requisition_id')) {
            Schema::table('expenses', function (Blueprint $table): void {
                $table->index('requisition_id', 'expenses_release_requisition_index');
            });
        }

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropUnique('expenses_requisition_once_unique');
        });
    }
};
