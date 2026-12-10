<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RequireActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->is_active === false) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'Akun Anda dinonaktifkan. Hubungi admin.';

            return $request->expectsJson() || $request->is('presensi/status') || $request->routeIs('presensi.store')
                ? response()->json(['message' => $message], 401)
                : redirect()->route('login')->withErrors(['account' => $message]);
        }

        return $next($request);
    }
}
