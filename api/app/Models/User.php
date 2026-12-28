<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    protected $fillable = ['name', 'email', 'password', 'role_id', 'client_id', 'active', 'access_hours'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'auth_version', 'avatar_path'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'is_super_admin' => 'boolean',
            'auth_version' => 'integer', 'access_hours' => 'array', 'two_factor_confirmed_at' => 'datetime', 'last_login_at' => 'datetime'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }
}
