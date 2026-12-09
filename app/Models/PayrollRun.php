<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    public const STATUS_DRAFT = 'Draft';

    public const STATUS_AWAITING_APPROVAL = 'Awaiting Approval';

    public const STATUS_FINALISED = 'Finalised';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_AWAITING_APPROVAL, self::STATUS_FINALISED];

    protected $fillable = [
        'reference',
        'period_month',
        'status',
        'notes',
        'prepared_by',
        'finalised_at',
        'approved_by',
        'approved_at',
        'approval_requested_at',
        'gross_total',
        'enpf_total',
        'employer_enpf_total',
        'paye_total',
        'deductions_total',
        'net_total',
    ];

    protected function casts(): array
    {
        return [
            'period_month' => 'date',
            'finalised_at' => 'datetime',
            'approved_at' => 'datetime',
            'approval_requested_at' => 'datetime',
            'gross_total' => 'decimal:2',
            'enpf_total' => 'decimal:2',
            'employer_enpf_total' => 'decimal:2',
            'paye_total' => 'decimal:2',
            'deductions_total' => 'decimal:2',
            'net_total' => 'decimal:2',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class)->orderBy('position');
    }

    public function obligations(): HasMany
    {
        return $this->hasMany(PayrollObligation::class);
    }

    public function obligationAmounts(): array
    {
        return [
            'net' => (float) $this->net_total,
            'paye' => (float) $this->paye_total,
            'enpf' => round((float) $this->enpf_total + (float) $this->employer_enpf_total, 2),
        ];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function awaitsApproval(): bool
    {
        return $this->status === self::STATUS_AWAITING_APPROVAL;
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function monthLabel(): string
    {
        return $this->period_month?->format('F Y') ?? '—';
    }

    /**
     * Recalculate the run's totals from its lines.
     */
    public function recalculateTotals(): void
    {
        $this->update([
            'gross_total' => round((float) $this->lines()->sum('gross'), 2),
            'enpf_total' => round((float) $this->lines()->sum('enpf'), 2),
            'employer_enpf_total' => round((float) $this->lines()->sum('employer_enpf'), 2),
            'paye_total' => round((float) $this->lines()->sum('paye'), 2),
            'deductions_total' => round((float) $this->lines()->sum('other_deductions'), 2),
            'net_total' => round((float) $this->lines()->sum('net'), 2),
        ]);
    }
}
