<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Branding extends Model
{
    protected $fillable = [
        'scope_key', 'scope', 'client_id', 'display_name', 'logo_path', 'background_path',
        'primary_color', 'secondary_color', 'accent_color', 'font_color', 'updated_by',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
