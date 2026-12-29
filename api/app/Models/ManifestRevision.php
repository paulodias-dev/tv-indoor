<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManifestRevision extends Model
{
    protected $fillable = ['scope_key', 'client_id', 'orientation', 'revision'];

    protected function casts(): array
    {
        return ['revision' => 'integer'];
    }
}
