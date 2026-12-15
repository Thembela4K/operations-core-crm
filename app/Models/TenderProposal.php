<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class TenderProposal extends Model
{
    use HasFactory;

    public const OUTCOME_WON = 'Won';

    public const OUTCOME_LOST = 'Lost';

    public const OUTCOMES = [self::OUTCOME_WON, self::OUTCOME_LOST];

    public const STATUSES = [
        'Draft',
        'Assigned',
        'In Progress',
        'Draft Submitted',
        'Finished Submitted',
        'On Hold',
        'Closed',
        'Cancelled',
    ];

    public const PRIORITIES = ['Low', 'Medium', 'High', 'Critical'];

    /**
     * What kind of procurement notice this actually is. ESPPRA is a source, not
     * a classification (report 3.2).
     */
    public const PROCUREMENT_TYPES = [
        'Open Tender',
        'Restricted Tender',
        'Request for Quotation',
        'Request for Proposal',
        'Expression of Interest',
        'Direct Procurement',
    ];

    /** Where the notice was found. */
    public const NOTICE_SOURCES = [
        'ESPPRA',
        'Newspaper',
        'Client Invitation',
        'Referral',
        'Website',
        'Other',
    ];

    public const RISKS = ['Low', 'Medium', 'High'];

    protected $fillable = [
        'outcome',
        'outcome_date',
        'tender_reference',
        'title',
        'procurement_type',
        'notice_source',
        'owner',
        'owner_email',
        'status',
        'priority',
        'rating',
        'risk',
        'progress_percent',
        'budget',
        'received_date',
        'closing_date',
        'brief',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'outcome_date' => 'date',
            'rating' => 'decimal:1',
            'budget' => 'decimal:2',
            'progress_percent' => 'integer',
            'received_date' => 'date',
            'closing_date' => 'date',
        ];
    }

    public function assignments(): MorphMany
    {
        return $this->morphMany(Assignment::class, 'assignable');
    }

    public function latestAssignment(): MorphOne
    {
        return $this->morphOne(Assignment::class, 'assignable')->latestOfMany();
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'tender_proposal_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(TenderShare::class)->latest('shared_at');
    }

    public function emailLogs(): MorphMany
    {
        return $this->morphMany(EmailLog::class, 'emailable');
    }

    public function reminderLogs(): MorphMany
    {
        return $this->morphMany(ReminderLog::class, 'remindable');
    }

    public function importantDates(): HasMany
    {
        return $this->hasMany(ImportantDate::class)->orderBy('due_date');
    }

    public function submissions(): MorphMany
    {
        return $this->morphMany(Submission::class, 'submittable');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canViewPortfolio()) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($user): void {
            $inner->whereHas('assignments', function (Builder $assignmentQuery) use ($user): void {
                $assignmentQuery->where('department_id', $user->department_id);
            })->orWhereHas('shares', function (Builder $shareQuery) use ($user): void {
                $shareQuery->where('user_id', $user->id);
            });
        });
    }

    /** Tenders that were submitted (won, lost, or still awaiting a decision). */
    public function scopeSubmitted($query)
    {
        return $query->where(function ($inner): void {
            $inner->whereNotNull('outcome')
                ->orWhereIn('status', ['Draft Submitted', 'Finished Submitted', 'Closed']);
        });
    }

}
