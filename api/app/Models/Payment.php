<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'invoice_id', 'provider', 'environment', 'external_id', 'status', 'amount_cents',
        'currency', 'confirmed_at', 'payload',
    ];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'payload' => 'array'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
