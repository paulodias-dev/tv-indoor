<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TvState extends Model
{
    protected $fillable = [
        'tv_device_id', 'client_id', 'connectivity_status', 'authorization_status', 'playback_status', 'content_mode',
        'last_seen_at', 'last_heartbeat_at', 'last_manifest_at', 'last_event_at', 'current_advertisement_id',
        'current_media_id', 'manifest_revision', 'orientation', 'app_version', 'browser', 'ip_address', 'user_agent',
        'error_code', 'error_message',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime', 'last_heartbeat_at' => 'datetime', 'last_manifest_at' => 'datetime',
            'last_event_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(TvDevice::class, 'tv_device_id');
    }

    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class, 'current_advertisement_id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'current_media_id');
    }
}
