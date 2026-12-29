<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class MediaExportItem extends Model
{
    protected $fillable = ['media_export_id', 'media_asset_id', 'status', 'bytes', 'error'];

    protected function casts(): array
    {
        return ['bytes' => 'integer'];
    }

    public function export(): BelongsTo
    {
        return $this->belongsTo(MediaExport::class, 'media_export_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
