<?php

use App\Http\Middleware\RequireActiveAccount;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\RequireChangedPassword;
use App\Http\Middleware\RequireEmployee;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        app()->booted(function () use ($middleware): void {
            if ($proxies = config('trustedproxy.proxies')) {
                $middleware->trustProxies(at: $proxies);
            }
        });

        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()?->role === 'admin' ? 'rekap.index' : 'beranda'));
        $middleware->web(append: [RequireActiveAccount::class]);
        $middleware->appendToPriorityList(StartSession::class, RequireActiveAccount::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireChangedPassword::class);
        $middleware->prependToPriorityList(RequireChangedPassword::class, RequireEmployee::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireAdmin::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $wantsJson = fn (Request $request) => $request->expectsJson()
            || $request->is('presensi/status')
            || ($request->is('presensi') && $request->isMethod('POST'));

        $exceptions->dontFlash(['face_descriptor', 'snapshot']);
        $exceptions->shouldRenderJsonWhen($wantsJson);
        $exceptions->render(fn (AuthenticationException $exception, Request $request) => $wantsJson($request)
            ? response()->json(['message' => 'Masuk untuk melanjutkan.'], 401)
            : null);
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($wantsJson) {
            $status = $exception->getStatusCode();
            $message = match ($status) {
                403 => $exception->getMessage() ?: 'Anda tidak memiliki izin untuk mengakses halaman ini.',
                404 => 'Halaman atau data tidak ditemukan.',
                405 => 'Metode permintaan tidak didukung.',
                413 => 'Ukuran permintaan terlalu besar.',
                419 => 'Sesi permintaan berakhir. Muat ulang halaman dan coba lagi.',
                default => null,
            };

            if ($message !== null) {
                return $wantsJson($request)
                    ? response()->json(['message' => $message], $status, $exception->getHeaders())
                    : response()->view('errors.request', ['message' => $message], $status, $exception->getHeaders());
            }
        });
    })->create();
