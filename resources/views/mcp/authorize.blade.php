@php
    /** @var \Laravel\Passport\Client $client */
    $redirect = parse_url((string) (collect($client->redirect_uris)->first() ?? ''), PHP_URL_HOST) ?: (string) collect($client->redirect_uris)->first();
@endphp
<x-filament-panels::layout.simple>
    <div class="fi-simple-page">
        <div class="fi-simple-page-content">
            <header class="fi-simple-header">
                <h1 class="fi-simple-header-heading flex items-center gap-2">
                    <x-filament::icon icon="tabler-robot" :size="\Filament\Support\Enums\IconSize::ExtraLarge" />
                    {{ trans('mcp.authorize.title', ['client' => $client->name]) }}
                </h1>

                <p class="fi-simple-header-subheading">
                    {{ trans('mcp.authorize.subtitle', ['client' => $client->name, 'user' => $user->username]) }}
                </p>
            </header>

            <div class="flex flex-col gap-4 text-sm">
                <ul class="list-disc ps-5 space-y-1">
                    <li>{{ trans('mcp.authorize.permissions') }}</li>
                    <li>{{ trans('mcp.authorize.activity') }}</li>
                    <li>{{ trans('mcp.authorize.revoke') }}</li>
                </ul>

                @if (filled($redirect))
                    <p class="text-gray-500 dark:text-gray-400">{{ trans('mcp.authorize.redirect', ['host' => $redirect]) }}</p>
                @endif

                <div class="flex gap-3">
                    <form method="post" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                        @csrf
                        <input type="hidden" name="state" value="{{ $request->state }}">
                        <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <x-filament::button type="submit" color="primary" class="w-full">
                            {{ trans('mcp.authorize.approve') }}
                        </x-filament::button>
                    </form>

                    <form method="post" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="state" value="{{ $request->state }}">
                        <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <x-filament::button type="submit" color="gray" class="w-full">
                            {{ trans('mcp.authorize.deny') }}
                        </x-filament::button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::layout.simple>
