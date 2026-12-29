<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class TvDevice extends Model
{
    use SoftDeletes;

    protected $fillable = ['client_id', 'point_id', 'name', 'orientation', 'status', 'active', 'notes'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(Point::class);
    }

    public function credential(): HasOne
    {
        return $this->hasOne(TvCredential::class);
    }

    public function state(): HasOne
    {
        return $this->hasOne(TvState::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TvSession::class);
    }

    public function commands(): HasMany
    {
        return $this->hasMany(TvCommand::class);
    }

    public function playEvents(): HasMany
    {
        return $this->hasMany(TvPlayEvent::class);
    }
}
