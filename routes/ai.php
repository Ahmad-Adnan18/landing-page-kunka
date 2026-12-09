<?php

use App\Http\Controllers\Mcp\McpAssetController;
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

Route::middleware([EnsureMcpEnabled::class, 'auth:api', 'active', 'role:superadmin|editor', 'throttle:20,1'])
    ->prefix('mcp/kunka')
    ->name('mcp.kunka.')
    ->group(function (): void {
        Route::post('/upload-media', [McpAssetController::class, 'uploadMedia'])->name('upload-media');
        Route::post('/import-docx', [McpAssetController::class, 'importDocx'])->name('import-docx');
    });
