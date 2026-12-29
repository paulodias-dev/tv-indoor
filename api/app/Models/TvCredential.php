<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TvCredential extends Model
{
    protected $fillable = ['tv_device_id', 'token_prefix', 'token_hash', 'token_version', 'issued_at', 'last_used_at', 'revoked_at', 'issued_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['token_version' => 'integer', 'issued_at' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(TvDevice::class, 'tv_device_id');
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }
}
