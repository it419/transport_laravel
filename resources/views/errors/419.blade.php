@extends('errors.layout')

@section('code', '419')
@section('title', 'Your session has expired')
@section('message', 'For your security you were signed out after a period without activity. Sign in again to continue.')
@section('actions')
    <x-ui.button :href="url('/login')" icon="log-out">Sign in again</x-ui.button>
@endsection
