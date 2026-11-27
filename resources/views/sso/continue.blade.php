@extends('errors.layout')

{{-- Shown when an old-system page is opened from outside the apps (a bookmark, a link in WhatsApp or an email): the
     person confirms with a click inside this app before the old system is opened (security review S15). --}}
@section('title', 'Open the old system?')
@section('message')
    You opened a link to the old system's page <strong class="font-semibold text-ink">{{ $path === '' ? 'Dashboard' : $path }}</strong> from outside the app. Continue only if you meant to open it.
@endsection
@section('actions')
    <x-ui.button :href="$url" icon="arrow-right">Continue</x-ui.button>
@endsection
