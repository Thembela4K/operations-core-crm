<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceDueReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice, public bool $overdue = false)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->overdue ? 'Invoice overdue — ' : 'Invoice due soon — ').$this->invoice->invoice_number,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.invoice-due-reminder',
            with: [
                'invoice' => $this->invoice,
                'client' => $this->invoice->client,
                'overdue' => $this->overdue,
            ],
        );
    }
}
