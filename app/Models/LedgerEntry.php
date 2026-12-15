<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    public const TYPE_DEBTOR = 'debtor';

    public const TYPE_CREDITOR = 'creditor';

    public const TYPES = [self::TYPE_DEBTOR, self::TYPE_CREDITOR];

    public const STATUSES = ['Outstanding', 'Part paid', 'Overdue', 'Paid', 'Written off'];

    protected $fillable = [
        'type',
        'name',
        'reference',
        'tin_number',
        'amount',
        'proposed',
        'confirmed_paid',
        'balance',
        'status',
        'entry_date',
        'due_date',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'proposed' => 'decimal:2',
            'confirmed_paid' => 'decimal:2',
            'balance' => 'decimal:2',
            'entry_date' => 'date',
            'due_date' => 'date',
        ];
    }

    public function outstandingBalance(): float
    {
        if (in_array($this->status, ['Paid', 'Written off'], true)) {
            return 0.0;
        }

        if ($this->type === self::TYPE_DEBTOR && $this->confirmed_paid === null) {
            return (float) $this->balance;
        }

        return round(max(0, (float) $this->amount - (float) $this->confirmed_paid), 2);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
