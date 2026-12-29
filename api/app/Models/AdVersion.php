<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class AdVersion extends Model
{
    protected $fillable = ['advertisement_id', 'version', 'status', 'snapshot', 'created_by', 'previewed_at', 'published_at'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'previewed_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class);
    }
}
