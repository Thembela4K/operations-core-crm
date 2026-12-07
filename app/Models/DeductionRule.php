<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeductionRule extends Model
{
    public const BASES = ['percent_gross' => 'Percentage of gross', 'fixed' => 'Fixed amount'];

    public const TARGETS = ['all' => 'All employees', 'department' => 'One department', 'employee' => 'One employee'];

    protected $fillable = ['name', 'basis', 'value', 'applies_to', 'department_id', 'user_id', 'is_active'];

    protected function casts(): array
    {
        return ['value' => 'decimal:4', 'is_active' => 'boolean'];
    }

    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where('is_active', true)->where(function (Builder $q) use ($user): void {
            $q->where('applies_to', 'all')
                ->orWhere(fn (Builder $d) => $d->where('applies_to', 'department')->where('department_id', $user->department_id))
                ->orWhere(fn (Builder $u) => $u->where('applies_to', 'employee')->where('user_id', $user->id));
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
