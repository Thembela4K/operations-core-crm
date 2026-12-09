<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollObligation extends Model
{
    public const LABELS = ['net' => 'Net wages', 'paye' => 'PAYE', 'enpf' => 'ENPF'];

    protected $fillable = ['payroll_run_id', 'kind', 'due_on', 'settled_on', 'settlement_reference'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'settled_on' => 'date'];
    }
}
