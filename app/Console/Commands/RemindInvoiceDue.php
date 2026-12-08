<?php

namespace App\Console\Commands;

use App\Mail\InvoiceDueReminderMail;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Emails a client when their invoice is about to fall due, and once more when
 * it has passed. Each invoice is only reminded once per kind.
 */
class RemindInvoiceDue extends Command
{
    protected $signature = 'invoices:remind-due {--days=5 : Days ahead to warn}';

    protected $description = 'Email clients whose invoices are falling due or are overdue';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $sent = 0;

        $invoices = Invoice::query()
            ->with('client')
            ->whereIn('status', ['Issued', 'Part Paid', 'Partially Paid'])
            ->where('balance_due', '>', 0)
            ->whereDate('due_date', '<=', now()->addDays($days)->toDateString())
            ->get();

        foreach ($invoices as $invoice) {
            $to = $invoice->client?->billing_email ?: $invoice->client?->email;

            if (blank($to)) {
                continue;
            }

            $overdue = $invoice->due_date->isPast();

            if (InvoiceReminder::query()->where('invoice_id', $invoice->id)->where('kind', $overdue ? 'overdue' : 'due')->exists()) {
                continue;
            }

            try {
                Mail::to($to)->send(new InvoiceDueReminderMail($invoice, $overdue));
            } catch (\Throwable $e) {
                report($e);
                $this->warn("Could not email {$to} for {$invoice->invoice_number}");

                continue;
            }

            InvoiceReminder::query()->create([
                'invoice_id' => $invoice->id,
                'kind' => $overdue ? 'overdue' : 'due',
                'sent_at' => now(),
                'recipient' => $to,
            ]);

            $sent++;
        }

        $this->info("Invoice reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
