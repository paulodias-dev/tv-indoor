<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TvPairing extends Model
{
    protected $fillable = [
        'public_id', 'code_display', 'code_hash', 'polling_secret_hash', 'orientation', 'status', 'client_id', 'point_id',
        'tv_device_id', 'device_name', 'app_version', 'browser', 'ip_address', 'user_agent', 'poll_count',
        'delivery_token_ciphertext', 'expires_at', 'last_polled_at', 'approved_at', 'approved_by', 'declined_at',
        'declined_by', 'cancelled_at', 'token_claimed_at',
    ];

    protected $hidden = ['code_hash', 'polling_secret_hash', 'delivery_token_ciphertext'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime', 'last_polled_at' => 'datetime', 'approved_at' => 'datetime',
            'declined_at' => 'datetime', 'cancelled_at' => 'datetime', 'token_claimed_at' => 'datetime',
            'poll_count' => 'integer',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(Point::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(TvDevice::class, 'tv_device_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending' && $this->expires_at?->isFuture();
    }
}
