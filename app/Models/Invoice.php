<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Invoice extends Model
{
    public const STATUS_DRAFT = 'Draft';

    public const STATUS_ISSUED = 'Issued';

    public const STATUS_SENT = 'Sent';

    public const STATUS_PARTIALLY_PAID = 'Partially Paid';

    public const STATUS_PAID = 'Paid';

    public const STATUS_OVERDUE = 'Overdue';

    public const STATUS_CANCELLED = 'Cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ISSUED,
        self::STATUS_SENT,
        self::STATUS_PARTIALLY_PAID,
        self::STATUS_PAID,
        self::STATUS_OVERDUE,
        self::STATUS_CANCELLED,
    ];

    /**
     * QuickBooks-style payment terms. "Due on receipt" is 0 days.
     */
    public const PAYMENT_TERMS = [
        'Due on receipt' => 0,
        'Net 15' => 15,
        'Net 30' => 30,
        'Net 45' => 45,
        'Net 60' => 60,
    ];

    protected $fillable = [
        'client_id',
        'source_type',
        'tender_proposal_id',
        'segment_percentage',
        'segment_label',
        'sales_quotation_id',
        'job_card_id',
        'department_id',
        'created_by',
        'invoice_number',
        'po_number',
        'status',
        'issue_date',
        'due_date',
        'subtotal',
        'discount_total',
        'vat_total',
        'total',
        'amount_paid',
        'balance_due',
        'notes',
        'terms',
        'ship_to',
        'ship_date',
        'ship_via',
        'customer_message',
        'issued_at',
        'sent_at',
        'paid_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'ship_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'vat_total' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'issued_at' => 'datetime',
            'sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function canEditDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT
            && $this->issued_at === null && $this->sent_at === null
            && $this->paid_at === null && $this->cancelled_at === null
            && (float) $this->amount_paid === 0.0 && ! $this->payments()->exists()
            && ! JournalEntry::query()->where('source_type', self::class)->where('source_id', $this->id)->exists();
    }

    public function canDiscardDraft(): bool
    {
        return $this->job_card_id === null && $this->sales_quotation_id === null && $this->canEditDraft();
    }

    public function canRecordPayment(): bool
    {
        return in_array($this->status, [self::STATUS_ISSUED, self::STATUS_SENT, self::STATUS_PARTIALLY_PAID, self::STATUS_OVERDUE], true)
            && (float) $this->balance_due > 0;
    }

    public function canMarkSent(): bool
    {
        return $this->sent_at === null
            && in_array($this->status, [self::STATUS_ISSUED, self::STATUS_OVERDUE], true);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function salesQuotation(): BelongsTo
    {
        return $this->belongsTo(SalesQuotation::class);
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(TenderProposal::class, 'tender_proposal_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('position');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('payment_date');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function canBeViewedBy(User $user): bool
    {
        return $user->canAccessInvoices()
            && ($user->canAccessModule('finance') || $this->created_by === $user->id);
    }

    public function canBeEditedBy(User $user): bool
    {
        return $user->is_active && $this->canEditDraft() && ($user->canManageFinance()
            || ($user->canCreateInvoices() && $this->created_by === $user->id
                && $this->sales_quotation_id === null && $this->job_card_id === null));
    }

    public function scopeOpenReceivable(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_ISSUED, self::STATUS_SENT, self::STATUS_PARTIALLY_PAID, self::STATUS_OVERDUE])
            ->where('balance_due', '>', 0);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->canAccessModule('finance') ? $query : $query->where('created_by', $user->id);
    }
}
