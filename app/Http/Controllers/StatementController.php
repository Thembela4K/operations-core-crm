<?php

namespace App\Http\Controllers;

use App\Mail\ClientStatementReminderMail;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Client statements: what each client owes, a printable statement, and a
 * payment reminder that is logged when it goes out.
 */
class StatementController extends Controller
{
    public function index(Request $request): View
    {
        $clients = Client::query()
            ->whereHas('invoices', fn ($query) => $query->where('balance_due', '>', 0))
            ->withCount(['invoices as unpaid_count' => fn ($query) => $query->where('balance_due', '>', 0)])
            ->withSum(['invoices as unpaid_total' => fn ($query) => $query->where('balance_due', '>', 0)], 'balance_due')
            ->withMin(['invoices as oldest_due' => fn ($query) => $query->where('balance_due', '>', 0)], 'due_date')
            ->orderByDesc('unpaid_total')
            ->paginate(15);

        return view('statements.index', [
            'clients' => $clients,
            'reminders' => EmailLog::query()
                ->where('category', 'invoice_reminder')
                ->latest()
                ->take(10)
                ->get(),
        ]);
    }

    public function show(Request $request, Client $client): View
    {
        return view('statements.show', [
            'client' => $client,
            'invoices' => $this->outstanding($client),
            'balance' => round((float) $this->outstanding($client)->sum('balance_due'), 2),
            'bank' => config('company.bank'),
            'footer' => config('company.footer'),
        ]);
    }

    public function remind(Request $request, Client $client): RedirectResponse
    {
        $invoices = $this->outstanding($client);
        $balance = round((float) $invoices->sum('balance_due'), 2);

        if ($invoices->isEmpty()) {
            return back()->with('warning', 'That client has nothing outstanding.');
        }

        $email = $client->billing_email ?: $client->email;

        if (blank($email)) {
            return back()->with('warning', 'That client has no email address on file.');
        }

        $subject = 'Statement of account — outstanding balance E'.number_format($balance, 2);

        try {
            Mail::to($email)->send(new ClientStatementReminderMail($client, $invoices, $balance, $subject));
            $status = 'Sent';
            $message = null;
        } catch (\Throwable $exception) {
            $status = 'Failed';
            $message = Str::limit($exception->getMessage(), 480);
        }

        EmailLog::query()->create([
            'emailable_type' => Client::class,
            'emailable_id' => $client->id,
            'category' => 'invoice_reminder',
            'recipient' => $email,
            'subject' => $subject,
            'status' => $status,
            'message' => $message,
            'sent_at' => $status === 'Sent' ? now() : null,
        ]);

        return back()->with(
            $status === 'Sent' ? 'success' : 'warning',
            $status === 'Sent'
                ? "Reminder sent to {$email}."
                : 'The reminder could not be sent. Check the mail log.',
        );
    }

    /**
     * @return \Illuminate\Support\Collection<int, Invoice>
     */
    private function outstanding(Client $client)
    {
        return Invoice::query()
            ->where('client_id', $client->id)
            ->whereNotIn('status', [Invoice::STATUS_CANCELLED])
            ->where('balance_due', '>', 0)
            ->orderBy('due_date')
            ->get();
    }
}
