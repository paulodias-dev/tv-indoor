<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiPlaybackDaily extends Model
{
    protected $table = 'bi_playback_daily';

    protected $fillable = [
        'day', 'client_id', 'tv_device_id', 'advertisement_id', 'media_asset_id', 'aggregation_key',
        'started_count', 'completed_count', 'failed_count', 'duration_ms', 'aggregated_at',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'date', 'started_count' => 'integer', 'completed_count' => 'integer',
            'failed_count' => 'integer', 'duration_ms' => 'integer', 'aggregated_at' => 'datetime',
        ];
    }
}
