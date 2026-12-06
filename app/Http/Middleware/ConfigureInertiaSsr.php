<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Disables Inertia SSR for admin, authentication, and account settings routes.
 */
class ConfigureInertiaSsr
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(
            'admin',
            'admin/*',
            'login',
            'forgot-password',
            'reset-password',
            'reset-password/*',
            'verify-email',
            'verify-email/*',
            'confirm-password',
            'settings',
            'settings/*',
        )) {
            config(['inertia.ssr.enabled' => false]);
        }

        return $next($request);
    }
}
