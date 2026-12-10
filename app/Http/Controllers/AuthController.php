<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:255', 'regex:'.User::USERNAME_PATTERN],
            'password' => ['required', 'string', 'max:72'],
        ]);
        $credentials['username'] = Str::lower($credentials['username']);
        $key = 'login:'.hash('sha256', $credentials['username'].'|'.$request->ip());
        $lock = $key.':locked';

        if (RateLimiter::tooManyAttempts($lock, 1)) {
            $seconds = RateLimiter::availableIn($lock);
            $message = "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.";

            $response = $request->expectsJson()
                ? response()->json(['message' => $message], 429)
                : response()->view('auth.login', ['loginError' => $message], 429);

            return $response->header('Retry-After', (string) $seconds);
        }

        if (strlen($credentials['password']) > 72 || str_contains($credentials['password'], "\0")
            || ! Auth::attempt($credentials + ['is_active' => true])) {
            if (RateLimiter::hit($key, 60) >= 5) {
                RateLimiter::hit($lock, 60);
                RateLimiter::clear($key);
            }

            $inactive = User::where('username', $credentials['username'])->where('is_active', false)->first();
            $message = $inactive && strlen($credentials['password']) <= 72
                && ! str_contains($credentials['password'], "\0")
                && Auth::getProvider()->validateCredentials($inactive, $credentials)
                ? 'Akun Anda nonaktif. Hubungi admin untuk mengaktifkannya.'
                : 'Nama pengguna atau kata sandi salah.';

            throw ValidationException::withMessages(['username' => $message]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');
        $request->session()->put(
            'password_hash_'.Auth::getDefaultDriver(),
            Auth::guard()->hashPasswordForCookie($request->user()->getAuthPassword()),
        );

        return $request->user()->must_change_password
            ? redirect()->route('password.edit')
            : redirect()->route($request->user()->role === 'admin' ? 'rekap.index' : 'presensi.show');
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', Rule::notIn([User::DEFAULT_PASSWORD])],
        ]);

        if (strlen($data['password']) > 72 || str_contains($data['password'], "\0")) {
            throw ValidationException::withMessages(['password' => 'Gunakan kata sandi maksimal 72 byte tanpa karakter NUL.']);
        }

        $user = $request->user();
        DB::transaction(function () use ($user, $data) {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($current->is_active && hash_equals($current->getAuthPassword(), $user->getAuthPassword()), 403);
            $user->update(['password' => $data['password'], 'must_change_password' => false]);
        });
        $request->session()->regenerate();

        return redirect()->route($user->role === 'admin' ? 'rekap.index' : 'presensi.show')->with('success', 'Kata sandi berhasil diganti.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
