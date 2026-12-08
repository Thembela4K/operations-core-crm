<?php

namespace App\Services;

use App\Models\CrmNotification;
use App\Models\Invoice;
use App\Models\LeaveApplication;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PayrollObligation;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ManagementObligationService
{
    public const WINDOW_DAYS = 7;

    public const AGED_DAYS = 30;

    public function snapshot(): array
    {
        $today = today();
        $invoices = Invoice::query()->openReceivable()->with('client:id,name')->get()
            ->map(fn (Invoice $invoice) => $this->row(
                'receivable', $invoice->invoice_number, $invoice->client?->name ?? 'Customer',
                (float) $invoice->balance_due, $invoice->due_date, route('invoices.show', $invoice, false), $today,
            ));

        $manual = LedgerEntry::query()
            ->whereNotIn('status', ['Paid', 'Written off'])
            ->where(function ($query): void {
                $query->where(fn ($q) => $q->where('type', LedgerEntry::TYPE_DEBTOR)->where('balance', '>', 0))
                    ->orWhere(fn ($q) => $q->where('type', LedgerEntry::TYPE_CREDITOR)->where('amount', '>', 0));
            })
            ->get()
            ->map(function (LedgerEntry $entry) use ($today): array {
                $creditor = $entry->type === LedgerEntry::TYPE_CREDITOR;
                // A proposal is not money paid. Old creditor rows have no verified payment figure.
                $balance = $entry->outstandingBalance();

                return $this->row($creditor ? 'payable' : 'receivable', $entry->reference ?: 'Manual #'.$entry->id,
                    $entry->name, $balance, $entry->due_date, route('ledger.index', absolute: false).'#ledger-entry-'.$entry->id, $today);
            })->filter(fn (array $row): bool => $row['balance'] > 0);

        $payroll = PayrollRun::query()->where('status', PayrollRun::STATUS_FINALISED)->with('obligations')->get()
            ->flatMap(function (PayrollRun $run) use ($today): array {
                $onFile = $run->obligations->keyBy('kind');
                $rows = [];
                foreach ($run->obligationAmounts() as $kind => $amount) {
                    $record = $onFile->get($kind);
                    if ($amount > 0 && ! $record?->settled_on) {
                        $rows[] = $this->row('payroll', $run->reference, PayrollObligation::LABELS[$kind].' · '.$run->monthLabel(),
                            $amount, $record?->due_on, route('payroll.show', $run, false).'#payroll-obligations', $today);
                    }
                }

                return $rows;
            });

        $rows = $invoices->concat($manual)->concat($payroll)
            ->sortBy(fn (array $row): string => $row['due']?->toDateString() ?? '9999-12-31')->values();

        return [
            'rows' => $rows,
            'today' => $today,
            'draftPayroll' => PayrollRun::query()->where('status', PayrollRun::STATUS_DRAFT)->whereDate('period_month', '<=', $today)->count(),
            'pendingLeave' => LeaveApplication::query()->pendingReview()->count(),
            'receivedThisMonth' => (float) Payment::query()
                ->whereBetween('payment_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()])->sum('amount'),
        ];
    }

    public function summary(Collection $rows, string $group): array
    {
        $rows = $rows->where('group', $group);

        return [
            'total' => $rows->sum('balance'),
            'overdue' => $rows->where('state', 'Overdue')->sum('balance'),
            'aged' => $rows->where('days_late', '>=', self::AGED_DAYS)->sum('balance'),
            'undated' => $rows->where('state', 'No due date')->count(),
        ];
    }

    public function notify(): int
    {
        $desk = $this->snapshot();
        $due = $desk['rows']->whereIn('state', ['Due soon', 'Due today', 'Overdue']);
        $count = 0;

        foreach (User::query()->where('is_active', true)->whereIn('role', [User::ROLE_DIRECTOR, User::ROLE_MANAGING_DIRECTOR])->get() as $user) {
            $overdue = $due->where('state', 'Overdue')->count();
            $today = $due->where('state', 'Due today')->count();
            $soon = $due->where('state', 'Due soon')->count();
            if ($due->isEmpty() && $desk['pendingLeave'] === 0 && $desk['draftPayroll'] === 0) {
                continue;
            }

            // Same-day retries and multiple scheduler instances must not create a second notification.
            $notice = CrmNotification::query()->firstOrCreate([
                'dedupe_key' => 'management-obligations:'.$desk['today']->toDateString().':'.$user->id,
            ], [
                'user_id' => $user->id,
                'type' => 'management_obligations',
                'title' => $overdue > 0 ? 'Financial risk: overdue payments' : 'Management actions due',
                'body' => "{$overdue} overdue, {$today} due today, {$soon} due in the next 7 days. "
                    ."{$desk['draftPayroll']} payroll drafts and {$desk['pendingLeave']} leave requests awaiting review.",
                'action_url' => route('reports.management', absolute: false),
            ]);
            $count += (int) $notice->wasRecentlyCreated;
        }

        return $count;
    }

    private function row(string $group, string $reference, string $name, float $amount, ?Carbon $due, string $url, Carbon $today): array
    {
        $days = $due ? (int) $today->diffInDays($due, false) : null;
        $state = match (true) {
            $days === null => 'No due date',
            $days < 0 => 'Overdue',
            $days === 0 => 'Due today',
            $days <= self::WINDOW_DAYS => 'Due soon',
            default => 'Upcoming',
        };

        return ['group' => $group, 'reference' => $reference, 'name' => $name, 'balance' => round($amount, 2),
            'due' => $due, 'state' => $state, 'days_late' => max(0, -($days ?? 0)), 'url' => $url];
    }
}
