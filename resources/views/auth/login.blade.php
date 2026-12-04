<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Sign in - {{ config('app.name') }}</title>
    </head>
    <body>
        <main>
            <h1>{{ config('app.name') }}</h1>
            @error('login')
                <p role="alert">{{ $message }}</p>
            @enderror
            @forelse ($providers as $provider)
                <p><a href="/auth/{{ $provider['name'] }}/redirect">Sign in with {{ $provider['label'] }}</a></p>
            @empty
                <p>No sign-in provider is configured. Set AUTH_PROVIDERS and its credentials.</p>
            @endforelse
        </main>
    </body>
</html>
