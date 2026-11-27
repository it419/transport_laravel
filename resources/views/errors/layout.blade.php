{{--
    Shared error page (403, 404, 419, 500, 503). Standalone on purpose: no auth(), no database, no navigation,
    so it still renders when the error is the database or the session. Sections: code, title, message, actions.
--}}
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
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
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-full flex-col bg-canvas font-sans text-ink antialiased">
    <header class="flex h-14 items-center bg-navy-950 px-5 shadow-[inset_0_-2px_0_var(--color-gold-500)]">
        <a href="{{ url('/') }}" class="flex items-center gap-3">
            <img src="{{ asset('images/logo.png') }}" alt="Kalgidhar Society" class="h-7 w-auto">
            <span class="hidden text-xs font-semibold uppercase tracking-[0.14em] text-navy-300 sm:inline">Transport</span>
        </a>
    </header>

    <main class="flex flex-1 items-center justify-center px-5 py-16">
        <div class="w-full max-w-md text-center">
            @hasSection('code')
                <p class="text-sm font-semibold tabular-nums text-gold-600 dark:text-gold-300">Error @yield('code')</p>
            @endif
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-ink sm:text-3xl">@yield('title')</h1>
            <p class="mt-3 text-sm leading-relaxed text-ink-muted">@yield('message')</p>
            <div class="mt-8 flex flex-wrap items-center justify-center gap-2">
                @hasSection('actions')
                    @yield('actions')
                @else
                    <x-ui.button :href="url('/')" icon="home">Go to Home</x-ui.button>
                    <x-ui.button variant="secondary" data-page-action="back">Go back</x-ui.button>
                @endif
            </div>
        </div>
    </main>

    <footer class="pb-6 text-center text-xs text-ink-subtle">Kalgidhar Society · Transport Management</footer>
    @include('partials.page-actions')
</body>
</html>
