<?php

namespace App\Mail;

use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PayrollApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public PayrollRun $run, public User $approver)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Payroll '.$this->run->reference.' approved');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payroll-approved', with: [
            'run' => $this->run,
            'approver' => $this->approver,
            'url' => route('payroll.show', $this->run),
        ]);
    }
}
