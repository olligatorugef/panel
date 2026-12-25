<?php

use App\Http\Middleware\Activity\TrackAPIKey;
use App\Http\Middleware\Api\AuthenticateIPAccess;
use App\Http\Middleware\Mcp\EnsureMcpIsEnabled;
use App\Http\Middleware\Mcp\EnsureOAuthKeys;
use App\Http\Middleware\Mcp\MarkActivityAsMcp;
use App\Http\Middleware\Mcp\RequireMcpCredentials;
use App\Http\Middleware\RequireTwoFactorAuthentication;
use App\Mcp\Servers\PelicanServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

Route::middleware([EnsureMcpIsEnabled::class, EnsureOAuthKeys::class])->group(function () {
    // The MCP endpoint for AI assistants. Clients sign in with an account API key or an OAuth
    // connection, and every tool call checks the user's permissions like the client API does.
    // The group also covers the GET and DELETE routes laravel/mcp registers next to the POST one.
    Mcp::web('/mcp', PelicanServer::class)
        ->middleware([MarkActivityAsMcp::class, 'auth:sanctum,mcp', TrackAPIKey::class, AuthenticateIPAccess::class, RequireMcpCredentials::class, 'throttle:api.mcp'])
        ->name('mcp');

    // OAuth discovery and dynamic client registration, as MCP clients expect them.
    Route::middleware('throttle:api.mcp')->group(fn () => Mcp::oauthRoutes());

    Route::prefix('oauth')->name('passport.')->group(function () {
        Route::post('/token', [AccessTokenController::class, 'issueToken'])
            ->middleware('throttle:api.mcp')
            ->name('token');

        // The consent screen sits behind the panel login and its 2FA requirement.
        Route::middleware(['web', 'auth', RequireTwoFactorAuthentication::class])->group(function () {
            Route::get('/authorize', [AuthorizationController::class, 'authorize'])->name('authorizations.authorize');
            Route::post('/authorize', [ApproveAuthorizationController::class, 'approve'])->name('authorizations.approve');
            Route::delete('/authorize', [DenyAuthorizationController::class, 'deny'])->name('authorizations.deny');
        });
    });
});
