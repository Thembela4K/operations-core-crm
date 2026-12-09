<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectScope extends Model
{
    public const STATUS_PENDING = 'Pending';
    public const STATUS_QUOTED = 'Quoted';
    public const STATUSES = [self::STATUS_PENDING, 'In Progress', self::STATUS_QUOTED];

    protected $fillable = [
        'project_id', 'department_id', 'title', 'instructions', 'due_date',
        'sales_quotation_id', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return ['due_date' => 'date'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SalesQuotation::class, 'sales_quotation_id');
    }
}
