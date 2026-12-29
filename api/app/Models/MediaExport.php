<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class MediaExport extends Model
{
    protected $fillable = ['user_id', 'client_id', 'status', 'disk', 'storage_key', 'bytes', 'expires_at', 'manifest', 'error', 'confirmed_by', 'confirmed_at'];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'expires_at' => 'datetime', 'manifest' => 'array', 'confirmed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(MediaExportItem::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
