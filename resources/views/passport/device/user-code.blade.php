<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Authorise a device - {{ config('app.name') }}</title>
    </head>
    <body>
        <main>
            <h1>Authorise a device</h1>
            @if (session('status') === 'authorization-approved')
                <p role="status">Device authorised. Return to your terminal.</p>
            @elseif (session('status') === 'authorization-denied')
                <p role="status">Device refused.</p>
            @endif
            @error('user_code')
                <p role="alert">{{ $message }}</p>
            @enderror
            <form method="get" action="{{ route('passport.device.authorizations.authorize') }}">
                <label for="user_code">Code shown in your terminal</label>
                <input id="user_code" name="user_code" value="{{ old('user_code') }}" autocomplete="off" required>
                <button type="submit">Continue</button>
            </form>
        </main>
    </body>
</html>
