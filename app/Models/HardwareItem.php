<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HardwareItem extends Model
{
    public const TYPES = ['Computer', 'Laptop', 'Printer', 'Server', 'Network device', 'Monitor', 'Phone', 'Other'];

    public const CONDITIONS = ['Working', 'Needs repair', 'Faulty', 'Damaged', 'Retired'];

    public const STATUSES = ['In use', 'Spare', 'Under repair', 'Retired'];

    protected $fillable = [
        'asset_tag', 'type', 'brand', 'model', 'serial_number', 'department_id', 'assigned_to',
        'condition', 'status', 'purchase_date', 'last_checked_at', 'checked_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'last_checked_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
