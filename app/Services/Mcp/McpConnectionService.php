<?php

namespace App\Services\Mcp;

use App\Facades\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

class McpConnectionService
{
    /**
     * The apps the user connected with OAuth and that can still act: a valid access
     * token, or a refresh token that can get a new one.
     *
     * @return Collection<int, array{client_id: string, name: string, connected_at: Carbon}>
     */
    public function list(User $user): Collection
    {
        return $this->activeTokens($user)
            ->with('client')
            ->get()
            ->groupBy('client_id')
            ->map(fn (Collection $tokens, string $clientId) => [
                'client_id' => $clientId,
                'name' => $tokens->first()->client->name ?? $clientId,
                'connected_at' => Carbon::parse($tokens->min('created_at')),
            ])
            ->values();
    }

    /**
     * Signs an app out: its access tokens, refresh tokens and pending codes stop working.
     */
    public function revoke(User $user, string $clientId): void
    {
        $tokens = Passport::token()->newQuery()->where('user_id', $user->id)->where('client_id', $clientId);
        $ids = $tokens->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        $name = Passport::client()->newQuery()->find($clientId)->name ?? $clientId;

        Activity::event('user:mcp.revoke')
            ->actor($user)
            ->subject($user)
            ->property('client', $name)
            ->transaction(function () use ($tokens, $ids, $user, $clientId) {
                $tokens->update(['revoked' => true]);
                Passport::refreshToken()->newQuery()->whereIn('access_token_id', $ids)->update(['revoked' => true]);
                Passport::authCode()->newQuery()->where('user_id', $user->id)->where('client_id', $clientId)->update(['revoked' => true]);
            });
    }

    /**
     * @return Builder<Token>
     */
    private function activeTokens(User $user): Builder
    {
        $now = Carbon::now();

        return Passport::token()->newQuery()
            ->where('user_id', $user->id)
            ->where('revoked', false)
            ->where(fn (Builder $query) => $query
                ->where('expires_at', '>', $now)
                ->orWhereHas('refreshToken', fn (Builder $refresh) => $refresh->where('revoked', false)->where('expires_at', '>', $now)));
    }
}
