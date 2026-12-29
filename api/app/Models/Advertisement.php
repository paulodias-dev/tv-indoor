<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class Advertisement extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'client_id', 'is_fallback', 'title', 'category', 'description', 'status', 'duration_seconds', 'starts_at',
        'ends_at', 'timezone', 'sort_order', 'version', 'previewed_at', 'published_at', 'paused_at', 'archived_at',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_fallback' => 'boolean', 'duration_seconds' => 'integer', 'sort_order' => 'integer', 'version' => 'integer',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'previewed_at' => 'datetime', 'published_at' => 'datetime',
            'paused_at' => 'datetime', 'archived_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(AdVariant::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(AdTarget::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AdVersion::class);
    }
}
