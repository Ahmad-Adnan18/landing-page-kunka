<?php

use App\Http\Middleware\ConfigureInertiaSsr;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            ConfigureInertiaSsr::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->encryptCookies(except: [
            'kunka_admin_pwa',
        ]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('admin', 'admin/*') && ($request->query('pwa') === '1' || $request->cookie('kunka_admin_pwa') === '1')) {
                return route('admin.login', absolute: false);
            }

            return route('login', absolute: false);
        });

        $middleware->redirectUsersTo(fn (): string => route('admin.dashboard', absolute: false));

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() === 419) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'ok' => false,
                        'message' => 'Sesi halaman telah berakhir. Silakan muat ulang halaman (F5) lalu coba lagi.',
                    ], 419);
                }

                return back()->with('error', 'Sesi halaman telah berakhir. Halaman sudah disegarkan, silakan ulangi penyimpanan Anda.');
            }

            if ($response->getStatusCode() === 413 && $request->header('X-Inertia')) {
                return back()->withErrors([
                    'image' => 'Ukuran total file unggahan melebihi batas server (maksimal 8 MB). Silakan pilih file yang lebih kecil.',
                ]);
            }

            return $response;
        });
    })->create();
