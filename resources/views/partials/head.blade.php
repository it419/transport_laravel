<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="application-name" content="{{ config('app.name') }}">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#0c1424">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<title>{{ $title ?? 'Dashboard' }} · {{ config('app.name') }}</title>
{{-- Apply the saved theme before the first paint (no flash). "system" or nothing follows the OS. --}}
<script nonce="{{ Vite::cspNonce() }}">
    (function () {
        try {
            var t = localStorage.getItem('theme');
            if (t === 'dark' || ((!t || t === 'system') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        } catch (e) {}
    })();
</script>
@fonts
