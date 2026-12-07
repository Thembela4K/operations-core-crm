<?php

namespace App\Observers;

use App\Services\FinanceRecordPdfService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;

class LedgerSourcePdfObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Model $record): void
    {
        // Derived ledger rows reuse the underlying record. Only render after its
        // amounts and related items have been committed.
        if ($record->exists && $record->fresh() !== null) {
            try {
                app(FinanceRecordPdfService::class)->get($record, true);
            } catch (\Throwable $error) {
                // Never undo a committed financial transaction; Download PDF can retry.
                report($error);
            }
        }
    }
}
