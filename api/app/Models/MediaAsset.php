<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class MediaAsset extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'client_id', 'scope', 'title', 'media_type', 'status', 'orientation', 'mime_type', 'extension',
        'original_bytes', 'duration_seconds', 'width', 'height', 'checksum_sha256', 'storage_key',
        'error_code', 'error_message', 'processed_at', 'last_played_at', 'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'original_bytes' => 'integer', 'duration_seconds' => 'integer', 'width' => 'integer', 'height' => 'integer',
            'processed_at' => 'datetime', 'last_played_at' => 'datetime', 'archived_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function objects(): HasMany
    {
        return $this->hasMany(MediaObject::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(AdVariant::class, 'media_asset_id');
    }

    public function isReady(): bool
    {
        return $this->status === 'ready' && ! $this->trashed();
    }
}
