<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireEmployee
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()->role === 'pegawai', 403);

        return $next($request);
    }
}
