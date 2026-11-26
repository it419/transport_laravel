<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @include('partials.head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
@php
    $user = auth()->user();
    $nav = app(\App\Shell\Navigation::class)->forUser($user, request()->route()?->getName());
    $collapsed = request()->cookie('tp_sidebar') === 'mini';
@endphp
<body class="min-h-full bg-canvas font-sans text-ink antialiased" x-data="shell(@js($collapsed))" @keydown.escape.window="drawer = false"
      @keydown.window.ctrl.k.prevent="openSearch()" @keydown.window.meta.k.prevent="openSearch()" @keydown.window.slash="slashSearch($event)" @open-search.window="openSearch()">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:shadow-lg">Skip to content</a>

    <div class="lg:flex">
        <div x-cloak x-show="drawer" x-transition.opacity class="fixed inset-0 z-40 bg-navy-950/40 lg:hidden" @click="drawer = false"></div>
        <x-shell.sidebar :nav="$nav" :user="$user" :collapsed="$collapsed" />

        <div class="relative min-w-0 flex-1">
            <div class="pointer-events-none absolute inset-x-0 top-0 hidden h-80 bg-[radial-gradient(55%_100%_at_25%_0%,rgb(231_170_58/0.07),transparent)] dark:block" aria-hidden="true"></div>
            {{-- Small screens: a slim bar to open the sidebar --}}
            <header class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-line bg-surface px-4 lg:hidden">
                <button type="button" class="-ml-1 rounded-md p-1.5 text-ink-muted hover:bg-surface-muted" @click="drawer = true" aria-label="Open menu">
                    <x-ui.icon name="menu" class="h-5 w-5" />
                </button>
                <a href="{{ route('home') }}" class="flex flex-1 items-center gap-2">
                    <span class="flex h-7 w-7 items-center justify-start overflow-hidden rounded-md bg-navy-950"><img src="{{ asset('images/logo.png') }}" alt="" class="ml-1 h-5 w-auto max-w-none"></span>
                    <span class="text-sm font-semibold text-ink">Transport</span>
                </a>
                <button type="button" @click="openSearch()" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-ink-subtle hover:bg-surface-muted hover:text-ink" aria-label="Search pages">
                    <x-ui.icon name="search" class="h-4 w-4" />
                </button>
            </header>

            <main id="main" class="relative mx-auto max-w-[96rem] px-4 py-6 sm:px-6 lg:px-8 lg:py-7">
                <h1 class="sr-only">{{ $title ?? 'Dashboard' }}</h1>
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Navigation as compact JSON for the sidebar search and the collapsed-sidebar flyouts (read by resources/js/app.js) --}}
    <script type="application/json" id="nav-data">{!! json_encode(app(\App\Shell\Navigation::class)->clientData($nav), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>

    <x-ui.toasts />
    @stack('scripts')
</body>
</html>
