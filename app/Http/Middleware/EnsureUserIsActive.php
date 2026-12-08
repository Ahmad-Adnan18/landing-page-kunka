<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks authenticated requests from deactivated admin/editor accounts.
 */
class EnsureUserIsActive
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson() || $request->is('mcp', 'mcp/*')) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Akun Anda sedang dinonaktifkan. Hubungi superadmin.',
                ], 403);
            }

            $loginRoute = ($request->is('admin', 'admin/*') && ($request->query('pwa') === '1' || $request->cookie('kunka_admin_pwa') === '1'))
                ? 'admin.login'
                : 'login';

            return redirect()->route($loginRoute)->withErrors([
                'email' => 'Akun Anda sedang dinonaktifkan. Hubungi superadmin.',
            ]);
        }

        return $next($request);
    }
}
