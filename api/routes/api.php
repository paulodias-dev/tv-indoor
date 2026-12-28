<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ScopeController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('health', fn () => response()->json(['status' => 'ok']));
    Route::middleware(['throttle:reset'])->group(function () {
        Route::post('auth/forgot-password', [AccountController::class, 'forgot']);
        Route::post('auth/reset-password', [AccountController::class, 'reset']);
    });
    Route::middleware(['auth:web', 'account.active', 'throttle:120,1'])->group(function () {
        Route::get('me', [AccountController::class, 'me']);
        Route::put('me', [AccountController::class, 'profile']);
        Route::put('me/password', [AccountController::class, 'password']);
        Route::post('me/avatar', [AccountController::class, 'uploadAvatar']);
        Route::get('me/avatar', [AccountController::class, 'avatar']);
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::put('users/{id}', [UserController::class, 'update'])->whereNumber('id');
        Route::patch('users/{id}/status', [UserController::class, 'status'])->whereNumber('id');
        Route::delete('users/{id}', [UserController::class, 'destroy'])->whereNumber('id');
        Route::get('roles', [RoleController::class, 'index']);
        Route::post('roles', [RoleController::class, 'store']);
        Route::put('roles/{id}', [RoleController::class, 'update'])->whereNumber('id');
        Route::get('scopes/clients', [ScopeController::class, 'index']);
        Route::get('scopes/operators', [ScopeController::class, 'operators']);
        Route::get('scopes/clients/{id}/assignments', [ScopeController::class, 'assignments'])->whereNumber('id');
        Route::put('scopes/clients/{id}/assignments', [ScopeController::class, 'assign'])->whereNumber('id');
        Route::get('settings', [SettingsController::class, 'index']);
        Route::get('settings/secrets', [SettingsController::class, 'secretStatus']);
        Route::put('settings/{key}', [SettingsController::class, 'update']);
        Route::get('audit', [AuditController::class, 'index']);
    });
});
