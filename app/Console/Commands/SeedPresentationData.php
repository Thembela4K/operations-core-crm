<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\PayslipRequest;
use App\Models\Payment;
use App\Models\User;
use App\Services\FinanceCalculatorService;
use App\Services\FinanceNumberService;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Presentation-only records: real Eswatini company names with invoices,
 * payments, expenses and one approved payroll from August 2026 onward.
 * Every row is tagged "Presentation data" so demo:clear can remove it.
 */
class SeedPresentationData extends Command
{
    public const MARKER = 'Presentation data';

    protected $signature = 'demo:presentation {--clear : Remove the presentation records instead of creating them}';

    protected $description = 'Create (or clear) presentation-only clients, invoices, payments, expenses and a payroll';

    public function handle(FinanceNumberService $numbers, FinanceCalculatorService $calc, PayrollService $payroll): int
    {
        if ($this->option('clear')) {
            return $this->clear();
        }

        $admin = User::query()->where('role', User::ROLE_BUSINESS_ADMIN)->orderBy('id')->firstOrFail();
        $department = Department::query()->where('name', 'like', '%Admin%')->first() ?? Department::query()->first();
        $vat = $calc->vatRatePercent();

        $companies = [
            ['Eswatini Water Services Corporation', 'EWSC', 'accounts@ewsc.co.sz'],
            ['Eswatini Electricity Company', 'EEC', 'billing@eec.co.sz'],
            ['MTN Eswatini', 'MTN', 'finance@mtn.co.sz'],
            ['Standard Bank Eswatini', 'SBS', 'payments@standardbank.co.sz'],
            ['Nedbank Eswatini', 'NED', 'ap@nedbank.co.sz'],
            ['Inyatsi Construction Group', 'INY', 'accounts@inyatsi.co.sz'],
            ['Ubombo Sugar Limited', 'UBO', 'finance@ubombo.co.sz'],
            ['Swaziland Building Society', 'SBS2', 'treasury@sbs.co.sz'],
        ];

        $clients = [];
        foreach ($companies as [$name, $code, $email]) {
            $clients[] = Client::query()->firstOrCreate(
                ['name' => $name],
                [
                    'client_code' => 'CLT-'.$code,
                    'email' => $email,
                    'billing_email' => $email,
                    'phone' => '(+268) 2'.random_int(400000, 499999),
                    'city' => 'Mbabane',
                    'country' => 'Eswatini',
                    'notes' => self::MARKER,
                    'is_active' => true,
                    'created_by' => $admin->id,
                ],
            );
        }

        $services = [
            ['Network installation and configuration', 18500],
            ['Fibre cabling — 12 drops', 9600],
            ['Managed support retainer', 7200],
            ['CCTV installation and commissioning', 24500],
            ['Server room air-conditioning service', 6300],
            ['Structured cabling survey', 4200],
            ['Firewall licence renewal', 11800],
        ];

        $invoices = 0;
        $payments = 0;

        foreach ([8, 9, 10, 11, 12] as $month) {
            foreach (array_slice($clients, 0, 5) as $index => $client) {
                $date = CarbonImmutable::create(2026, $month, min(26, 4 + $index * 4));
                [$description, $price] = $services[($month + $index) % count($services)];

                $subtotal = $price;
                $vatTotal = round($subtotal * $vat / 100, 2);
                $total = round($subtotal + $vatTotal, 2);
                $paid = $month === 12 ? 0 : ($index % 3 === 0 ? $total : round($total * 0.5, 2));

                $invoice = Invoice::query()->create([
                    'client_id' => $client->id,
                    'department_id' => $department?->id,
                    'created_by' => $admin->id,
                    'invoice_number' => $numbers->invoiceNumber(),
                    'status' => $paid >= $total ? Invoice::STATUS_PAID : ($paid > 0 ? Invoice::STATUS_PARTIALLY_PAID : Invoice::STATUS_ISSUED),
                    'issue_date' => $date->toDateString(),
                    'due_date' => $date->addDays(30)->toDateString(),
                    'subtotal' => $subtotal,
                    'vat_total' => $vatTotal,
                    'total' => $total,
                    'amount_paid' => $paid,
                    'balance_due' => round($total - $paid, 2),
                    'notes' => self::MARKER,
                    'terms' => 'Net 30',
                ]);

                $invoice->items()->create([
                    'description' => $description,
                    'quantity' => 1,
                    'unit_price' => $price,
                    'line_total' => $price,
                    'taxable' => true,
                    'position' => 1,
                ]);

                $invoices++;

                if ($paid > 0) {
                    Payment::query()->create([
                        'invoice_id' => $invoice->id,
                        'payment_number' => $numbers->paymentNumber(),
                        'payment_date' => $date->addDays(18)->toDateString(),
                        'amount' => $paid,
                        'method' => 'Bank transfer',
                        'reference' => 'PRES-'.$invoice->id,
                        'recorded_by' => $admin->id,
                    ]);
                    $payments++;
                }
            }

            foreach ([
                ['Electricity — Eswatini Electricity Company', 6850, 'Utilities'],
                ['Water — Eswatini Water Services', 1240, 'Utilities'],
                ['Internet and connectivity', 3200, 'Internet & Telecom'],
                ['Fuel and travel', 4800, 'Travel'],
                ['Technical consumables', 2650, 'Office Supplies'],
            ] as [$payee, $amount, $category]) {
                Expense::query()->create([
                    'expense_number' => $numbers->expenseNumber(),
                    'category' => $category,
                    'expense_type' => 'Operational',
                    'payee' => $payee,
                    'description' => $payee,
                    'expense_date' => CarbonImmutable::create(2026, $month, 5)->toDateString(),
                    'amount' => $amount,
                    'total_amount' => $amount,
                    'status' => 'Recorded',
                    'notes' => self::MARKER,
                    'created_by' => $admin->id,
                ]);
            }
        }

        // Creditors: the monthly bills the business owes, entered against the
        // month they belong to. Rent is one of them, so it is not an expense.
        $creditors = [
            ['Jenny Internet — fibre link', 3200],
            ['MTN Eswatini — phone lines', 2150],
            ['Eswatini Electricity Company', 6850],
            ['Eswatini Water Services Corporation', 1240],
            ['Mbabane Office Rent — Sokhamlilo House', 14500],
            ['Inyatsi Construction — subcontractor', 9800],
        ];

        foreach ([8, 9, 10, 11, 12] as $month) {
            foreach ($creditors as $index => [$name, $amount]) {
                $settled = $month < 12 && $index % 3 !== 2;
                $paid = $settled ? $amount : ($index % 2 === 0 ? round($amount * 0.5, 2) : 0);
                $entryDate = CarbonImmutable::create(2026, $month, 3 + $index);

                LedgerEntry::query()->create([
                    'type' => LedgerEntry::TYPE_CREDITOR,
                    'name' => $name,
                    'reference' => 'CR-'.$month.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                    'amount' => $amount,
                    'proposed' => $amount,
                    'confirmed_paid' => $paid,
                    'balance' => round($amount - $paid, 2),
                    'status' => $paid >= $amount ? 'Paid' : ($paid > 0 ? 'Part paid' : 'Outstanding'),
                    'entry_date' => $entryDate->toDateString(),
                    'due_date' => $entryDate->addDays(30)->toDateString(),
                    'notes' => self::MARKER,
                    'created_by' => $admin->id,
                ]);
            }
        }

        // One finalised, approved payroll for November with payslips.
        $md = User::query()->where('role', User::ROLE_MANAGING_DIRECTOR)->first();
        $director = User::query()->where('role', User::ROLE_DIRECTOR)->first();
        $staff = User::query()->whereIn('role', [User::ROLE_DEPARTMENT_USER, User::ROLE_RECEPTION])
            ->where('is_active', true)->orderBy('name')->limit(5)->get();

        $run = PayrollRun::query()->firstOrCreate(
            ['reference' => 'PR-PRES-2026-11'],
            [
                'period_month' => '2026-11-01',
                'status' => PayrollRun::STATUS_FINALISED,
                'prepared_by' => $director?->id ?? $admin->id,
                'approved_by' => $md?->id,
                'approved_at' => CarbonImmutable::create(2026, 11, 28, 9),
                'finalised_at' => CarbonImmutable::create(2026, 11, 28, 9),
                'approval_requested_at' => CarbonImmutable::create(2026, 11, 27, 15),
                'notes' => self::MARKER,
            ],
        );

        if ($run->lines()->count() === 0) {
            $position = 1;
            $totals = ['gross' => 0, 'enpf' => 0, 'employer' => 0, 'paye' => 0, 'net' => 0];

            foreach ($staff as $person) {
                $gross = 12000 + ($position * 3500);
                $result = $payroll->compute($gross, 0);

                PayrollLine::query()->create([
                    'payroll_run_id' => $run->id,
                    'user_id' => $person->id,
                    'employee_name' => $person->name,
                    'job_title' => $person->department?->name ? $person->department->name.' Officer' : 'Officer',
                    'is_external' => false,
                    'gross' => $gross,
                    'enpf' => $result['enpf'],
                    'employer_enpf' => $result['employer_enpf'],
                    'taxable' => $result['taxable'],
                    'paye' => $result['paye'],
                    'other_deductions' => 0,
                    'net' => $result['net'],
                    'position' => $position++,
                ]);

                $totals['gross'] += $gross;
                $totals['enpf'] += $result['enpf'];
                $totals['employer'] += $result['employer_enpf'];
                $totals['paye'] += $result['paye'];
                $totals['net'] += $result['net'];

                PayslipRequest::query()->updateOrCreate(
                    ['user_id' => $person->id, 'payroll_run_id' => $run->id],
                    [
                        'status' => PayslipRequest::STATUS_APPROVED,
                        'requested_at' => CarbonImmutable::create(2026, 11, 28, 9),
                        'decided_by' => $md?->id ?? $admin->id,
                        'decided_at' => CarbonImmutable::create(2026, 11, 28, 9),
                        'decision_note' => 'Approved with the payroll.',
                    ],
                );
            }

            $run->update([
                'gross_total' => $totals['gross'],
                'enpf_total' => $totals['enpf'],
                'employer_enpf_total' => $totals['employer'],
                'paye_total' => $totals['paye'],
                'net_total' => $totals['net'],
            ]);
        }

        $this->info("Clients: ".count($clients)." | Invoices: {$invoices} | Payments: {$payments} | Payroll: {$run->reference} | Payslips: ".$run->lines()->count());

        return self::SUCCESS;
    }

    private function clear(): int
    {
        $invoices = Invoice::query()->where('notes', self::MARKER)->pluck('id');
        Payment::query()->whereIn('invoice_id', $invoices)->delete();
        Invoice::query()->whereIn('id', $invoices)->delete();
        Expense::query()->where('notes', self::MARKER)->delete();

        $runs = PayrollRun::query()->where('notes', self::MARKER)->pluck('id');
        PayslipRequest::query()->whereIn('payroll_run_id', $runs)->delete();
        PayrollLine::query()->whereIn('payroll_run_id', $runs)->delete();
        PayrollRun::query()->whereIn('id', $runs)->delete();

        LedgerEntry::query()->where('notes', self::MARKER)->delete();
        Client::query()->where('notes', self::MARKER)->delete();

        $this->info('Presentation records removed.');

        return self::SUCCESS;
    }
}
