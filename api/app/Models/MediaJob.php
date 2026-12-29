<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class MediaJob extends Model
{
    protected $fillable = ['media_asset_id', 'job_type', 'idempotency_key', 'status', 'attempts', 'payload', 'error', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
