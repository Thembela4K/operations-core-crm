<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class YearPlan extends Model
{
    public const CATEGORIES = [
        'Yearly Objective',
        'Subscription',
        'New Tender',
        'Ongoing Tender',
        'Licence',
    ];

    public const STATUSES = ['Planned', 'In Progress', 'Done', 'Cancelled'];

    protected $fillable = [
        'year', 'category', 'title', 'details', 'owner', 'status', 'target_date', 'completed_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'target_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }
}
