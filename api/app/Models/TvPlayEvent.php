<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TvPlayEvent extends Model
{
    protected $fillable = [
        'tv_device_id', 'client_id', 'tv_session_id', 'advertisement_id', 'media_asset_id', 'event_id', 'event_type',
        'occurred_at', 'received_at', 'duration_ms', 'payload',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'received_at' => 'datetime', 'duration_ms' => 'integer', 'payload' => 'array'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(TvDevice::class, 'tv_device_id');
    }

    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class);
    }
}
