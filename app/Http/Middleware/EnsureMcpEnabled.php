<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows Superadmin to pause external MCP server access globally from Pengaturan Situs.
 */
class EnsureMcpEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Setting::getValue('mcp_enabled', '1') !== '1') {
            return response()->json([
                'jsonrpc' => '2.0',
                'error' => [
                    'code' => -32001,
                    'message' => 'Akses Remote MCP Server sedang dinonaktifkan oleh Superadmin.',
                ],
            ], 503);
        }

        return $next($request);
    }
}
