<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffContract extends Model
{
    protected $fillable = ['user_id', 'started_on', 'ends_on', 'job_description', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['started_on' => 'date', 'ends_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpenEnded(): bool
    {
        return $this->ends_on === null;
    }

    public function hasExpired(): bool
    {
        return $this->ends_on !== null && $this->ends_on->isPast();
    }

    /**
     * Days until the contract runs out; null when it has no end date.
     */
    public function daysRemaining(): ?int
    {
        return $this->ends_on === null ? null : (int) now()->startOfDay()->diffInDays($this->ends_on->startOfDay(), false);
    }

    public function statusLabel(): string
    {
        if ($this->isOpenEnded()) {
            return 'Open ended';
        }

        if ($this->hasExpired()) {
            return 'Expired';
        }

        return $this->daysRemaining() <= 60 ? 'Expiring soon' : 'Active';
    }
}
