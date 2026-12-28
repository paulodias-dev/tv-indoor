<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanVersion extends Model
{
    protected $fillable = [
        'plan_id', 'version', 'name', 'description', 'price_cents', 'currency', 'billing_period',
        'period_days', 'max_tvs', 'max_users', 'max_media', 'storage_bytes', 'features',
        'active', 'effective_from',
    ];

    protected function casts(): array
    {
        return ['features' => 'array', 'active' => 'boolean', 'effective_from' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function limits(): array
    {
        return array_filter([
            'tvs' => $this->max_tvs,
            'users' => $this->max_users,
            'media' => $this->max_media,
            'storage_bytes' => $this->storage_bytes,
        ], static fn ($value) => $value !== null);
    }
}
