<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

final class AccountController extends Controller
{
    public function me(Request $r)
    {
        $u = $r->user();

        return response()->json(['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'client_id' => $u->client_id,
            'client_name' => $u->client?->name, 'role' => $u->role->name, 'super_admin' => $u->is_super_admin,
            'permissions' => app(Access::class)->permissions($u), 'two_factor_enabled' => $u->two_factor_confirmed_at !== null,
            'avatar_url' => $u->avatar_path ? '/api/v1/me/avatar?v='.$u->updated_at->timestamp : null]);
    }

    public function profile(Request $r)
    {
        $data = $r->validate(['name' => 'required|string|max:150']);
        $r->user()->update($data);
        Audit::record('profile.update', $r->user());

        return $this->me($r);
    }

    public function forgot(Request $r)
    {
        $email = strtolower(trim($r->validate(['email' => 'required|email|max:191'])['email']));
        Password::sendResetLink(['email' => $email, 'active' => true]);

        return response()->json(['message' => 'Se a conta estiver apta, enviaremos as instruções de recuperação.']);
    }

    public function reset(Request $r)
    {
        $data = $r->validate(['email' => 'required|email|max:191', 'token' => 'required|string', 'password' => ['required', 'confirmed', PasswordRule::min(12)]]);
        $data['email'] = strtolower(trim($data['email']));
        $status = Password::reset([...$data, 'active' => true], function (User $user, string $password) {
            $this->rotatePassword($user, $password);
            Audit::record('auth.password_reset', $user);
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => ['Link inválido ou expirado.']]);
        }

        return response()->json(['message' => 'Senha redefinida.']);
    }

    public function password(Request $r)
    {
        $data = $r->validate(['current_password' => 'required|string', 'password' => ['required', 'confirmed', PasswordRule::min(12)]]);
        $user = $r->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['Senha atual inválida.']]);
        }
        $this->rotatePassword($user, $data['password']);
        Audit::record('auth.password_change', $user);
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return response()->json(['message' => 'Senha alterada. Entre novamente.']);
    }

    private function rotatePassword(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            $locked->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60), 'auth_version' => $locked->auth_version + 1])->save();
            DB::table('sessions')->where('user_id', $locked->id)->delete();
        });
    }

    public function uploadAvatar(Request $r)
    {
        $r->validate(['avatar' => 'required|file|mimes:jpeg,png,webp|max:10240|dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096']);
        $user = $r->user();
        $image = (new ImageManager(new Driver))->read($r->file('avatar')->getRealPath())->cover(256, 256);
        $path = 'avatars/'.$user->id.'/'.Str::uuid().'.jpg';
        $disk = Storage::disk('local');
        abort_unless($disk->put($path, (string) $image->toJpeg(quality: 82, strip: true)), 503);
        try {
            $old = DB::transaction(function () use ($user, $path) {
                $locked = User::lockForUpdate()->findOrFail($user->id);
                $old = $locked->avatar_path;
                $locked->forceFill(['avatar_path' => $path])->save();
                Audit::record('profile.avatar', $locked);

                return $old;
            });
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
        if ($old) {
            $disk->delete($old);
        }
        $r->user()->refresh();

        return $this->me($r);
    }

    public function avatar(Request $r)
    {
        $path = $r->user()->avatar_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'avatar.jpg', ['Cache-Control' => 'no-store, private', 'Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }
}
