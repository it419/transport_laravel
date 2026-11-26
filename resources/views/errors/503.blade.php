@extends('errors.layout')

@section('code', '503')
@section('title', 'Down for maintenance')
@section('message', 'Transport is being updated and will be back shortly. Thank you for your patience.')
@section('actions')
    <x-ui.button data-page-action="reload">Try again</x-ui.button>
@endsection
