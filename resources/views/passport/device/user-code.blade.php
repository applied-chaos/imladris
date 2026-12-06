@extends('layouts.standalone')

@section('title', 'Authorise a device')

@section('content')
    <h1>Authorise a device</h1>
    @if (session('status') === 'authorization-approved')
        <div class="alert alert--ok" role="status"><x-icon name="check" /><div class="grow">Device authorised. Return to your terminal.</div></div>
        <div class="standalone-actions standalone-actions--stack">
            <a class="btn btn--primary" href="{{ url('/') }}">Open Imladris</a>
            <a class="btn" href="{{ route('passport.device') }}">Authorise another device</a>
        </div>
    @elseif (session('status') === 'authorization-denied')
        <div class="alert" role="status"><x-icon name="info" /><div class="grow">Device refused.</div></div>
        <div class="standalone-actions standalone-actions--stack">
            <a class="btn btn--primary" href="{{ url('/') }}">Open Imladris</a>
            <a class="btn" href="{{ route('passport.device') }}">Authorise another device</a>
        </div>
    @else
        <p class="standalone-text">Enter the code that <code>imladris login</code> shows in your terminal.</p>
        <form method="get" action="{{ route('passport.device.authorizations.authorize') }}">
            <div class="field">
                <label class="label" for="user_code">Code shown in your terminal</label>
                <input class="input input--code @error('user_code') is-invalid @enderror" id="user_code" name="user_code" value="{{ old('user_code') }}" autocomplete="off" autocapitalize="characters" spellcheck="false" required @error('user_code') aria-describedby="user_code_error" @enderror>
                @error('user_code')
                    <p class="error-text" id="user_code_error"><x-icon name="alert" class="icon--sm" />{{ $message }}</p>
                @enderror
            </div>
            <div class="standalone-actions standalone-actions--stack"><button class="btn btn--primary" type="submit">Continue</button></div>
        </form>
    @endif
@endsection
