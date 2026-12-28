<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    protected $fillable = ['client_id', 'scope', 'name', 'code', 'permissions', 'protected'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'protected' => 'boolean'];
    }
}
