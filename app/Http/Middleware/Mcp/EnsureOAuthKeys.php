<?php

namespace App\Http\Middleware\Mcp;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;

class EnsureOAuthKeys
{
    /**
     * Passport signs the OAuth tokens with a key pair. It is created the first time an
     * MCP client uses OAuth, so installs that never turn MCP on do not need one.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (!config('passport.private_key') && !file_exists(Passport::keyPath('oauth-private.key'))) {
            Artisan::call('passport:keys');
        }

        return $next($request);
    }
}
