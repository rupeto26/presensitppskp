<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireAdmin
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()->role === 'admin', 403, 'Halaman ini hanya dapat diakses oleh administrator.');

        return $next($request);
    }
}
