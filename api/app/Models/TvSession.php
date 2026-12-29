<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TvSession extends Model
{
    protected $fillable = [
        'public_id', 'tv_device_id', 'client_id', 'status', 'started_at', 'last_seen_at', 'ended_at', 'close_reason',
        'orientation', 'app_version', 'browser', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'last_seen_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(TvDevice::class, 'tv_device_id');
    }
}
