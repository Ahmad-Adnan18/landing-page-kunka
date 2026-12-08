<?php

use App\Http\Middleware\EnsureMcpEnabled;
use App\Mcp\Servers\KunkaMcpServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Mcp::oauthRoutes();

if ($registerRoute = Route::getRoutes()->getByName('mcp.oauth.register')) {
    $registerRoute->middleware('throttle:20,1');
}

Mcp::web('/mcp/kunka', KunkaMcpServer::class)
    ->middleware([EnsureMcpEnabled::class, 'auth:api', 'active', 'role:superadmin|editor', 'throttle:60,1'])
    ->name('mcp.kunka');
