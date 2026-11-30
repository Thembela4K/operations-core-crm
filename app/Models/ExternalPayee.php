<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A person paid by the company who is not on the staff list: a contractor,
 * casual labourer or consultant.
 */
class ExternalPayee extends Model
{
    protected $fillable = ['name', 'position', 'default_gross', 'is_active'];

    protected function casts(): array
    {
        return [
            'default_gross' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
