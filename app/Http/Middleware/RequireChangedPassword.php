<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireChangedPassword
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->must_change_password) {
            $url = route('password.edit');

            return $request->expectsJson() || $request->routeIs('presensi.store', 'presensi.status')
                ? response()->json(['message' => 'Ganti kata sandi sebelum melanjutkan.', 'password_url' => $url], 403)
                : redirect($url);
        }

        return $next($request);
    }
}
