@extends('layouts.standalone')

@section('title', 'Authorise '.$client->name)

@section('content')
    <h1>Authorise {{ $client->name }}</h1>
    <p class="standalone-text">Signed in as <b>{{ $user->display_name }}</b>.</p>
    <div class="alert alert--warn"><x-icon name="alert" /><div class="grow">Approve only if you started this login yourself. The device gets your access to Imladris.</div></div>
    <div class="standalone-actions">
        <form method="post" action="{{ route('passport.device.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="btn btn--primary" type="submit">Approve</button>
        </form>
        <form method="post" action="{{ route('passport.device.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="btn" type="submit">Deny</button>
        </form>
    </div>
@endsection
