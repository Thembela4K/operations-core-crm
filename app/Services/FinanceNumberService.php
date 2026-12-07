<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\DeliveryNote;
use App\Models\JobCard;
use App\Models\Payment;
use App\Models\PurchaseRecord;
use App\Models\Requisition;
use App\Models\SalesOrder;
use App\Models\SalesQuotation;
use App\Models\Supplier;
use App\Models\Ticket;

class FinanceNumberService
{
    public function clientCode(): string
    {
        return $this->highestNext(Client::class, 'client_code', 'CLT');
    }

    public function salesQuotationNumber(): string
    {
        return $this->next(SalesQuotation::class, 'quotation_number', 'QUO');
    }

    public function invoiceNumber(): string
    {
        return $this->highestNext(Invoice::class, 'invoice_number', 'INV');
    }

    public function jobCardNumber(): string
    {
        return $this->next(JobCard::class, 'job_card_number', 'JOB');
    }

    public function salesOrderNumber(): string
    {
        return $this->next(SalesOrder::class, 'order_number', 'SO');
    }

    public function deliveryNoteNumber(): string
    {
        return $this->next(DeliveryNote::class, 'delivery_note_number', 'DN');
    }

    public function paymentNumber(): string
    {
        return $this->next(Payment::class, 'payment_number', 'REC');
    }

    public function ticketNumber(): string
    {
        return $this->next(Ticket::class, 'ticket_number', 'TKT');
    }

    public function expenseNumber(): string
    {
        return $this->next(Expense::class, 'expense_number', 'EXP');
    }

    public function requisitionNumber(): string
    {
        return $this->next(Requisition::class, 'requisition_number', 'REQ');
    }

    public function supplierCode(): string
    {
        return $this->next(Supplier::class, 'supplier_code', 'SUP');
    }

    public function purchaseNumber(): string
    {
        return $this->next(PurchaseRecord::class, 'purchase_number', 'PUR');
    }

    public function taskNumber(): string
    {
        return $this->next(\App\Models\CrmTask::class, 'task_number', 'TSK');
    }

    public function journalEntryNumber(): string
    {
        return $this->next(\App\Models\JournalEntry::class, 'entry_number', 'JE');
    }

    /**
     * Payroll runs are numbered by month, e.g. PR-2026-12.
     */
    public function payrollReference(\Illuminate\Support\Carbon $period): string
    {
        return 'PR-'.$period->format('Y-m');
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $modelClass */
    private function highestNext(string $modelClass, string $column, string $prefix): string
    {
        $stem = $prefix.'-'.now()->format('Y').'-';
        $highest = 0;

        foreach ($modelClass::query()->where($column, 'like', $stem.'%')->select($column)->cursor() as $record) {
            $number = (string) $record->getAttribute($column);
            if (preg_match('/^'.preg_quote($stem, '/').'([0-9]{4,12})$/iD', $number, $matches)) {
                $highest = max($highest, (int) $matches[1]);
            }
        }

        return $stem.sprintf('%04d', $highest + 1);
    }

    /**
     * @param  class-string  $modelClass
     */
    private function next(string $modelClass, string $column, string $prefix): string
    {
        $year = now()->format('Y');
        $pattern = "{$prefix}-{$year}-%";
        $last = $modelClass::query()
            ->where($column, 'like', $pattern)
            ->orderByDesc('id')
            ->value($column);
        $lastNumber = $last ? (int) substr((string) $last, -4) : 0;

        return sprintf('%s-%s-%04d', $prefix, $year, $lastNumber + 1);
    }
}
