<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Claim extends Model
{
    public const STATUS_SUBMITTED = 'Submitted';

    public const STATUS_APPROVED = 'Approved';

    public const STATUS_REJECTED = 'Rejected';

    public const STATUS_PAID = 'Paid';

    public const STATUSES = [self::STATUS_SUBMITTED, self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_PAID];

    public const CATEGORIES = ['Travel', 'Meals', 'Accommodation', 'Office Supplies', 'Fuel', 'Communication', 'Other'];

    protected $fillable = [
        'claim_number', 'user_id', 'department_id', 'title', 'category', 'description',
        'amount', 'status', 'submitted_at', 'decided_by', 'decided_at', 'decision_note', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public static function canDecide(User $user): bool
    {
        return $user->canManageExpenses() || $user->isHr() || $user->isManagingDirector();
    }

    public function canBeViewedBy(User $user): bool
    {
        return $this->user_id === $user->id || self::canDecide($user);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function documents(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

}
