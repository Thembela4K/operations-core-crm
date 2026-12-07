<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Forwarding extends Model
{
    protected $fillable = ['forwardable_type', 'forwardable_id', 'kind', 'label', 'forwarded_by', 'forwarded_at', 'note'];

    protected function casts(): array
    {
        return ['forwarded_at' => 'datetime'];
    }

    public function forwardedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'forwarded_by');
    }
}
