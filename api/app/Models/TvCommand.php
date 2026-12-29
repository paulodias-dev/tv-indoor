<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TvCommand extends Model
{
    protected $fillable = [
        'public_id', 'tv_device_id', 'client_id', 'command_type', 'status', 'idempotency_key', 'payload', 'result',
        'requested_by', 'requested_at', 'expires_at', 'delivered_at', 'acknowledged_at', 'delivery_attempts',
        'error_code', 'error_message',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array', 'result' => 'array', 'requested_at' => 'datetime', 'expires_at' => 'datetime',
            'delivered_at' => 'datetime', 'acknowledged_at' => 'datetime', 'delivery_attempts' => 'integer',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(TvDevice::class, 'tv_device_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
