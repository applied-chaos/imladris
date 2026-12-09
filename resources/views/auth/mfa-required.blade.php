@extends('layouts.standalone')

@section('title', 'Second factor required')

@section('content')
    <p class="standalone-status">403</p>
    <h1>Second factor required</h1>
    <p class="standalone-text" role="alert">Imladris needs your identity provider to confirm a second factor. {{ $why }}</p>
    <p class="standalone-text">Sign in to your identity provider with multi-factor authentication, then try again. If you already did, ask an administrator to check what the provider reports.</p>
    <div class="standalone-actions"><a class="btn btn--primary" href="/login">Try again</a></div>
@endsection
