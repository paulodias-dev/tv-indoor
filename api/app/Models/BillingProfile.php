<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;

class BillingProfile extends Model
{
    use Notifiable;

    protected $fillable = [
        'client_id', 'tax_id', 'legal_name', 'email', 'postal_code', 'street', 'number',
        'complement', 'neighborhood', 'city', 'state', 'country',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function isComplete(): bool
    {
        foreach (['tax_id', 'legal_name', 'email', 'postal_code', 'street', 'number', 'neighborhood', 'city', 'state', 'country'] as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        return true;
    }
}
