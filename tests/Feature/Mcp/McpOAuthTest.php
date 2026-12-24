<?php

use App\Http\Middleware\RequireTwoFactorAuthentication;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Mcp\McpConnectionService;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

beforeEach(function () {
    config()->set('panel.mcp.enabled', true);
});

function oauthClient(string $redirect = 'https://client.example.com/callback'): array
{
    return test()->postJson('/oauth/register', [
        'client_name' => 'Test Assistant',
        'redirect_uris' => [$redirect],
    ])->assertCreated()->json();
}

function pkce(): array
{
    $verifier = Str::random(64);

    return [$verifier, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
}

function authorizeUrl(array $client, string $challenge): string
{
    return '/oauth/authorize?' . http_build_query([
        'response_type' => 'code',
        'client_id' => $client['client_id'],
        'redirect_uri' => $client['redirect_uris'][0],
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'scope' => 'mcp:use',
        'state' => 'state-123',
    ]);
}

/**
 * Runs the whole OAuth flow for the user and returns the token response.
 */
function connectWithOAuth(User $user): array
{
    $client = oauthClient();
    [$verifier, $challenge] = pkce();

    test()->actingAs($user)->get(authorizeUrl($client, $challenge))->assertOk()->assertSee('Test Assistant');

    $redirect = test()->post('/oauth/authorize', [
        'state' => 'state-123',
        'client_id' => $client['client_id'],
        'auth_token' => session('authToken'),
    ])->assertRedirect()->headers->get('Location');

    parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);
    expect($query['state'])->toBe('state-123');

    // The client exchanges the code without the browser session.
    auth()->forgetGuards();
    test()->flushSession();

    return test()->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client['client_id'],
        'redirect_uri' => $client['redirect_uris'][0],
        'code_verifier' => $verifier,
        'code' => $query['code'],
    ])->assertOk()->json() + ['client_id' => $client['client_id']];
}

function mcpWithBearer(string $token, string $method, array $params = [])
{
    auth()->forgetGuards();

    return test()->withHeader('Authorization', 'Bearer ' . $token)
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
}

it('hides the oauth endpoints while mcp is disabled', function () {
    config()->set('panel.mcp.enabled', false);

    $this->getJson('/.well-known/oauth-authorization-server')->assertNotFound();
    $this->postJson('/oauth/register', ['redirect_uris' => ['https://client.example.com/cb']])->assertNotFound();
    $this->postJson('/oauth/token')->assertNotFound();
});

it('publishes the oauth metadata mcp clients discover', function () {
    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
        ->assertJsonPath('token_endpoint', url('/oauth/token'))
        ->assertJsonPath('registration_endpoint', url('/oauth/register'));

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate');
});

it('sends guests to the panel login before the consent screen', function () {
    $client = oauthClient();
    [, $challenge] = pkce();

    $this->withHeader('Accept', 'text/html')->get(authorizeUrl($client, $challenge))->assertRedirect(route('filament.app.auth.login'));
});

it('requires 2fa on the consent screen when the panel requires it', function () {
    config()->set('panel.auth.2fa_required', RequireTwoFactorAuthentication::LEVEL_ADMIN + 1);
    $client = oauthClient();
    [, $challenge] = pkce();

    $response = $this->actingAs(User::factory()->create())->get(authorizeUrl($client, $challenge));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->not->toContain('client.example.com');
});

it('lets an assistant connect with oauth and use the tools', function () {
    [$user] = generateTestAccount();

    $token = connectWithOAuth($user);

    expect($token)->toHaveKeys(['access_token', 'refresh_token']);

    $result = json_decode(mcpWithBearer($token['access_token'], 'tools/call', ['name' => 'whoami', 'arguments' => []])
        ->assertOk()->json('result.content.0.text'), true);

    expect($result['username'])->toBe($user->username)
        ->and($result['connection'])->toBe(['type' => 'oauth', 'client' => 'Test Assistant']);
});

it('refreshes oauth tokens', function () {
    $user = User::factory()->create();
    $token = connectWithOAuth($user);

    $refreshed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $token['refresh_token'],
        'client_id' => $token['client_id'],
    ])->assertOk()->json();

    mcpWithBearer($refreshed['access_token'], 'tools/list')->assertOk();
});

it('lists and revokes oauth connections', function () {
    $user = User::factory()->create();
    $token = connectWithOAuth($user);
    $connections = $this->app->make(McpConnectionService::class);

    expect($connections->list($user)->pluck('name')->all())->toBe(['Test Assistant']);

    $connections->revoke($user, $token['client_id']);

    expect($connections->list($user))->toBeEmpty();
    mcpWithBearer($token['access_token'], 'tools/list')->assertUnauthorized();
    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $token['refresh_token'],
        'client_id' => $token['client_id'],
    ])->assertStatus(400);

    expect(ActivityLog::query()->where('event', 'user:mcp.revoke')->where('actor_id', $user->id)->exists())->toBeTrue();
});

it('refuses oauth tokens without the mcp scope', function () {
    $user = User::factory()->create();

    Passport::actingAs($user, [], 'mcp');

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertForbidden();

    Passport::actingAs($user, ['mcp:use'], 'mcp');

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk();
});
