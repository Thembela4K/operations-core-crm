<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\PayrollRun;
use App\Models\PurchaseRecord;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FinanceRecordPdfService
{
    private const LETTERHEAD_TAG = 'finance-record-letterhead-v2:';
    public const MODELS = [
        'payroll' => PayrollRun::class,
        'ledger' => LedgerEntry::class,
        'invoice' => Invoice::class,
        'purchase' => PurchaseRecord::class,
        'expense' => Expense::class,
    ];

    public function versions(Model $record): Builder
    {
        return Document::query()->where('documentable_type', $record->getMorphClass())
            ->where('documentable_id', $record->getKey())
            ->where('category', Document::CATEGORY_FINANCE_RECORD);
    }

    public function get(Model $record, bool $refresh = false): Document
    {
        return DB::transaction(function () use ($record, $refresh): Document {
            $locked = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            $disk = Storage::disk('local');

            if (! $refresh && ! ($locked instanceof Invoice)) {
                $latest = $this->versions($locked)->latest('id')->first();
                if ($latest && str_starts_with((string) $latest->tags, self::LETTERHEAD_TAG) && $disk->exists($latest->path)) {
                    return $latest;
                }
            }

            [$view, $data] = $this->template($locked);
            $html = view($view, $data)->render();
            $tag = self::LETTERHEAD_TAG.hash('sha256', $html);
            $latest = $this->versions($locked)->latest('id')->first();
            if ($latest && $latest->tags === $tag && $disk->exists($latest->path)) {
                return $latest;
            }

            $name = preg_replace('/[^a-zA-Z0-9._-]/', '-', $this->reference($locked)).'.pdf';
            // The payroll schedule is an upright page like every other document.
            $bytes = $this->renderHtml($html);

            $path = 'documents/record-pdfs/'.class_basename($locked).'/'.$locked->getKey().'/'.hash('sha256', $bytes).'.pdf';
            if (! $disk->put($path, $bytes)) {
                throw new \RuntimeException('Could not store the finance record PDF.');
            }

            $document = new Document([
                'category' => Document::CATEGORY_FINANCE_RECORD,
                'title' => $this->typeLabel($locked).' PDF',
                'tags' => $tag,
                'is_generated' => true,
                'original_name' => $name,
                'stored_name' => basename($path),
                'path' => $path,
                'mime_type' => 'application/pdf',
                'size' => strlen($bytes),
                'uploaded_by' => auth()->id(),
            ]);
            $document->documentable()->associate($locked);
            $document->save();

            return $document;
        });
    }

    public function renderHtml(string $html, bool $landscape = false): string
    {
        $renderer = new Dompdf(new Options([
            'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false,
            'chroot' => [public_path()], 'defaultFont' => 'DejaVu Sans',
        ]));
        $renderer->loadHtml($html, 'UTF-8');
        $renderer->setPaper('a4', $landscape ? 'landscape' : 'portrait');
        $renderer->render();

        $bytes = $renderer->output();
        unset($renderer);
        // Dompdf holds cyclic page and canvas references until PHP collects them.
        gc_collect_cycles();

        return $bytes;
    }

    public function reference(Model $record): string
    {
        return match (true) {
            $record instanceof PayrollRun => $record->reference,
            $record instanceof LedgerEntry => $record->reference ?: strtoupper($record->type).'-'.$record->id,
            $record instanceof Invoice => $record->invoice_number,
            $record instanceof PurchaseRecord => $record->purchase_number,
            $record instanceof Expense => $record->expense_number,
        };
    }

    public function typeLabel(Model $record): string
    {
        return match (true) {
            $record instanceof PayrollRun => 'Payroll',
            $record instanceof LedgerEntry => ucfirst($record->type),
            $record instanceof Invoice => 'Invoice',
            $record instanceof Expense, $record instanceof PurchaseRecord => 'Creditor',
        };
    }

    private function template(Model $record): array
    {
        if ($record instanceof PayrollRun) {
            return ['payroll.print', [
                'run' => $record->load(['lines', 'preparer']),
                'bank' => config('company.bank'),
                'pdfMode' => true,
            ]];
        }

        if ($record instanceof Invoice) {
            return ['invoices.print', ['invoice' => $record->load(['client', 'items.catalogItem']), 'pdfMode' => true]];
        }

        $type = strtolower($this->typeLabel($record));
        $row = match (true) {
            $record instanceof LedgerEntry => [
                'name' => $record->name, 'amount' => (float) $record->amount,
                'balance' => $record->outstandingBalance(), 'status' => $record->status,
                'proposed' => (float) $record->proposed, 'due' => $record->due_date,
            ],
            $record instanceof PurchaseRecord => [
                'name' => $record->supplier?->name ?? 'Unknown supplier',
                'amount' => (float) $record->amount, 'balance' => in_array($record->status, ['Paid', 'Cancelled'], true) ? 0.0 : (float) $record->amount,
                'status' => $record->status, 'due' => $record->expected_date,
            ],
            $record instanceof Expense => [
                'name' => $record->payee ?: 'Expense', 'amount' => (float) $record->total_amount,
                'balance' => in_array($record->status, ['Paid', 'Cancelled'], true) ? 0.0 : (float) $record->total_amount,
                'status' => $record->status, 'due' => null,
            ],
        };

        return ['ledger.print', [
            'debtors' => collect($type === 'debtor' ? [$row] : []),
            'creditors' => collect($type === 'creditor' ? [$row] : []),
            'debtorTotal' => $row['amount'], 'creditorTotal' => $row['amount'],
            'debtorBalance' => $row['balance'], 'creditorBalance' => $row['balance'],
            'notes' => $record->notes, 'from' => null, 'to' => null,
            'recordType' => $type, 'recordReference' => $this->reference($record),
            'recordStatus' => $row['status'], 'recordDue' => $row['due'],
            'recordDate' => $record->updated_at ?? $record->created_at,
            'pdfMode' => true,
        ]];
    }
}
