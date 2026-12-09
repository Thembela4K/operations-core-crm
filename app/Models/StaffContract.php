<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffContract extends Model
{
    /** Standard terms, in months. Data collectors are project-based, so they
     *  have no fixed term and the end date is entered by hand. */
    public const CATEGORIES = [
        'Full Time Employee' => 12,
        'Trainee' => 6,
        'Intern' => 3,
        'Data Collector' => null,
    ];

    protected $fillable = ['user_id', 'category', 'started_on', 'ends_on', 'job_description', 'notes', 'created_by'];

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

    /**
     * How much of the contract has run, as a percentage. Moves forward as the
     * calendar does — that is the point of the timeline bar.
     */
    public function progressPercent(): float
    {
        if ($this->isOpenEnded()) {
            return 0.0;
        }

        $total = max(1, $this->started_on->startOfDay()->diffInDays($this->ends_on->startOfDay()));
        $elapsed = $this->started_on->startOfDay()->diffInDays(now()->startOfDay());
        $elapsed = max(0, min($total, $elapsed));

        return round($elapsed / $total * 100, 1);
    }

    public function isWithinRenewalWindow(): bool
    {
        $days = $this->daysRemaining();

        return $days !== null && $days >= 0 && $days <= 60;
    }

    public function timelineTone(): string
    {
        if ($this->isOpenEnded()) {
            return 'open';
        }

        if ($this->hasExpired()) {
            return 'expired';
        }

        return $this->isWithinRenewalWindow() ? 'soon' : 'active';
    }


    public function defaultMonths(): ?int
    {
        return self::CATEGORIES[$this->category] ?? null;
    }

    /**
     * The default end date for the category, or null when the term is project
     * based and has to be entered.
     */
    public static function defaultEndFor(string $category, \Carbon\CarbonInterface $startedOn): ?\Carbon\CarbonInterface
    {
        $months = self::CATEGORIES[$category] ?? null;

        return $months === null ? null : $startedOn->copy()->addMonthsNoOverflow($months);
    }

}
