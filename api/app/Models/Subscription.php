<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $fillable = [
        'client_id', 'plan_id', 'plan_version_id', 'status', 'price_cents', 'currency', 'billing_period',
        'period_days', 'limits', 'features', 'starts_at', 'next_due_at', 'grace_until', 'suspended_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'limits' => 'array', 'features' => 'array', 'starts_at' => 'datetime', 'next_due_at' => 'datetime',
            'grace_until' => 'datetime', 'suspended_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isEntitled(): bool
    {
        return in_array($this->status, ['active', 'grace'], true);
    }
}
