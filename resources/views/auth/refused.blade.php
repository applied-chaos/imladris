@extends('layouts.standalone')

@section('title', 'Not allowed')

@section('content')
    <p class="standalone-status">403</p>
    <h1>Not allowed</h1>
    <p class="standalone-text" role="alert">You signed in, but this account is not allowed to sign in to imladris.</p>
    <p class="standalone-text">Ask an administrator to add your email address or username to the allowlist, then try again.</p>
    <div class="standalone-actions"><a class="btn btn--primary" href="/login">Try again</a></div>
@endsection
