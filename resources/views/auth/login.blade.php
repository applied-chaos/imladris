@extends('layouts.standalone')

@section('title', 'Sign in')

@section('content')
    <div class="standalone-mark"><svg aria-hidden="true"><use href="/icons.svg#brand" /></svg></div>
    <h1>Sign in to Imladris</h1>
    <p class="standalone-text">Use your organisation account. Only people on the allowlist can sign in.</p>
    @error('login')
        <div class="alert alert--bad" role="alert"><x-icon name="alert-octagon" /><div class="grow">{{ $message }}</div></div>
    @enderror
    @if ($providers === [])
        <div class="alert alert--warn" role="alert"><x-icon name="alert" /><div class="grow">No sign-in provider is configured. Set <code>AUTH_PROVIDERS</code> and its credentials.</div></div>
    @else
        <div class="standalone-actions standalone-actions--stack">
            @foreach ($providers as $provider)
                <a class="btn {{ $loop->first ? 'btn--primary' : '' }}" href="/auth/{{ $provider['name'] }}/redirect">Sign in with {{ $provider['label'] }}</a>
            @endforeach
        </div>
    @endif
@endsection
