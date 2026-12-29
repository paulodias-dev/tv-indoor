<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'responsible_name', 'phone', 'email', 'active', 'status'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'client_assigns')->withTrashed();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function billingProfile(): HasOne
    {
        return $this->hasOne(BillingProfile::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function points(): HasMany
    {
        return $this->hasMany(Point::class);
    }

    public function tvDevices(): HasMany
    {
        return $this->hasMany(TvDevice::class);
    }

    public function brandings(): HasMany
    {
        return $this->hasMany(Branding::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function isOperational(): bool
    {
        return $this->active && in_array($this->status, ['prospect', 'active'], true);
    }
}
