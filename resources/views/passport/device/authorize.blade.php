<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Authorise {{ $client->name }} - {{ config('app.name') }}</title>
    </head>
    <body>
        <main>
            <h1>Authorise {{ $client->name }}</h1>
            <p>Signed in as {{ $user->display_name }}. Approve only if you started this login yourself.</p>
            <form method="post" action="{{ route('passport.device.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit">Approve</button>
            </form>
            <form method="post" action="{{ route('passport.device.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit">Deny</button>
            </form>
        </main>
    </body>
</html>
