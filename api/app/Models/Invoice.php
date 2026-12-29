<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'client_id', 'subscription_id', 'number', 'idempotency_key', 'status', 'amount_cents', 'currency',
        'due_at', 'paid_at', 'gateway', 'gateway_environment', 'gateway_reference', 'payment_url', 'pix_qr_code', 'metadata',
    ];

    protected $hidden = ['pix_qr_code', 'metadata'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'paid_at' => 'datetime', 'metadata' => 'array'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(BillingNotification::class);
    }

    public function publicData(): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'client_id' => $this->client_id,
            'subscription_id' => $this->subscription_id, 'status' => $this->status,
            'amount_cents' => $this->amount_cents, 'currency' => $this->currency,
            'due_at' => $this->due_at?->toISOString(), 'paid_at' => $this->paid_at?->toISOString(),
            'payment_url' => $this->payment_url, 'pix_available' => filled($this->pix_qr_code),
            'gateway' => $this->gateway, 'gateway_environment' => $this->gateway_environment,
        ];
    }
}
