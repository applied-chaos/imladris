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
            <p><a href="/auth/oidc/redirect">Sign in with your identity provider</a></p>
        </main>
    </body>
</html>
