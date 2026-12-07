<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollLine extends Model
{
    protected $fillable = [
        'payroll_run_id',
        'user_id',
        'employee_name',
        'job_title',
        'is_external',
        'gross',
        'enpf',
        'employer_enpf',
        'taxable',
        'paye',
        'other_deductions',
        'manual_deductions',
        'automatic_deductions',
        'net',
        'notes',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'is_external' => 'boolean',
            'gross' => 'decimal:2',
            'enpf' => 'decimal:2',
            'employer_enpf' => 'decimal:2',
            'taxable' => 'decimal:2',
            'paye' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'manual_deductions' => 'decimal:2',
            'automatic_deductions' => 'array',
            'net' => 'decimal:2',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
