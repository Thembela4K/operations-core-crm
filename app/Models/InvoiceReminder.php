<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceReminder extends Model
{
    protected $fillable = ['invoice_id', 'kind', 'sent_at', 'recipient'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
