<?php

namespace App\Http\Middleware\Mcp;

use App\Facades\LogTarget;
use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class RequireMcpCredentials
{
    /**
     * MCP clients sign in with an account API key or an OAuth access token that was
     * granted the MCP scope. A browser session is not accepted, so a page cannot make
     * an assistant act in the user's name, and application keys are refused because
     * the MCP tools act as the user.
     *
     * Everything logged during the request is marked as done through MCP.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $token = $request->user()?->currentAccessToken();

        $allowed = ($token instanceof ApiKey && $token->key_type === ApiKey::TYPE_ACCOUNT)
            || ($token instanceof AccessToken && $token->can(Registrar::OAUTH_SCOPE));

        throw_unless($allowed, new AccessDeniedHttpException('The MCP endpoint requires an account API key or an OAuth connection.'));

        LogTarget::setVia('mcp');

        return $next($request);
    }
}
