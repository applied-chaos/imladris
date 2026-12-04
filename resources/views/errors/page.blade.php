@php
    $status = $exception->getStatusCode();
    $page = \App\Http\ErrorPage::for($status);
@endphp
@extends('layouts.standalone')

@section('title', $page->title())

@section('content')
    <p class="standalone-status">{{ $status }}</p>
    <h1>{{ $page->title() }}</h1>
    <p class="standalone-text">{{ $page->message() }}</p>
    <div class="standalone-actions"><a class="btn btn--primary" href="/">Go to the home page</a></div>
@endsection
