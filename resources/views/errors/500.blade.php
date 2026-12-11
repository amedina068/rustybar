@extends('errors.layout')

@section('code', '500')
@section('title', 'The server had an error')

@section('message')
    <p>rustybar did not complete the request. Try again in a few minutes.</p>
    <p>If you operate this instance, run <code>php artisan rustybar:doctor</code>. Then read the log of the container: <code>docker logs rustybar</code>.</p>
    <a class="action" href="/">Go to the dashboard</a>
@endsection
