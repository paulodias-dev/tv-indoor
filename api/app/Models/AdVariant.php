<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class AdVariant extends Model
{
    protected $fillable = ['advertisement_id', 'orientation', 'media_asset_id', 'audio_asset_id', 'rendered_media_id', 'volume_percent', 'status', 'duration_seconds', 'error_message'];

    protected function casts(): array
    {
        return ['volume_percent' => 'integer', 'duration_seconds' => 'integer'];
    }

    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    public function audio(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'audio_asset_id');
    }

    public function renderedMedia(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'rendered_media_id');
    }
}
