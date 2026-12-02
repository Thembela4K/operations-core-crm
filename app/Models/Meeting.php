<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Meeting extends Model
{
    public const TYPES = ['Physical', 'Virtual'];

    protected $fillable = [
        'title',
        'agenda',
        'stakeholders',
        'starts_at',
        'ends_at',
        'type',
        'location',
        'meeting_link',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'meeting_attendees')->withTimestamps();
    }

    public function isVirtual(): bool
    {
        return $this->type === 'Virtual';
    }

    /**
     * Meetings a person is involved in: their own, or ones they are tagged in.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $inner) use ($user): void {
            $inner->where('created_by', $user->id)
                ->orWhereHas('attendees', fn (Builder $attendee) => $attendee->whereKey($user->id));
        });
    }

    /**
     * Today and tomorrow — what the dashboard shows.
     */
    public function scopeUpcomingForDashboard(Builder $query): Builder
    {
        return $query->whereDate('starts_at', '>=', now()->toDateString())
            ->whereDate('starts_at', '<=', now()->addDay()->toDateString())
            ->orderBy('starts_at');
    }
}
