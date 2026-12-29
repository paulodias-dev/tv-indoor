<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class MediaObject extends Model
{
    protected $fillable = ['media_asset_id', 'kind', 'disk', 'storage_key', 'bytes', 'checksum_sha256', 'status', 'deleted_at'];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'deleted_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
