<?php

namespace App\Mail;

use App\Models\PayrollRun;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PayrollApprovalRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public PayrollRun $run, public string $approveUrl)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Payroll requiring your approval — '.$this->run->monthLabel(),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payroll-approval', with: [
            'run' => $this->run,
            'approveUrl' => $this->approveUrl,
        ]);
    }
}
