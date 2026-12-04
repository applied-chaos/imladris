<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Not allowed - {{ config('app.name') }}</title>
    </head>
    <body>
        <main>
            <h1>{{ config('app.name') }}</h1>
            <p role="alert">You signed in, but this account is not allowed to sign in to {{ config('app.name') }}.</p>
            <p>Ask an administrator to add your email address or username to the allowlist, then <a href="/login">try again</a>.</p>
        </main>
    </body>
</html>
