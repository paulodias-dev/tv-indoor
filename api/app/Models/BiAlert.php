<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiAlert extends Model
{
    protected $fillable = [
        'public_id', 'client_id', 'type', 'severity', 'status', 'fingerprint', 'title', 'message', 'context',
        'first_detected_at', 'last_detected_at', 'read_at', 'read_by', 'resolved_at', 'resolved_by', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array', 'first_detected_at' => 'datetime', 'last_detected_at' => 'datetime',
            'read_at' => 'datetime', 'resolved_at' => 'datetime', 'expires_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
