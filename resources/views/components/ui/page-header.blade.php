@props(['title', 'description' => null, 'breadcrumbs' => [], 'banner' => false, 'icon' => null])
{{--
    Top of every page: breadcrumbs, title, one line of context, actions on the right (default slot).
    breadcrumbs: ['Fleet' => url, 'Vehicles' => null] (the last one, the current page, has no link).
    banner: a navy band with gold rings (the Home welcome block's look) for pages that are otherwise plain, such as
    short forms; icon: an icon name for the gold tile beside the title (banner only).
--}}
@if ($banner)
    <div data-banner {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-2xl bg-navy-950 px-5 py-5 text-white shadow-card ring-1 ring-navy-800 sm:px-6 dark:bg-surface dark:ring-line']) }}>
        <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full border border-gold-400/15" aria-hidden="true"></span>
        <span class="pointer-events-none absolute -right-4 -top-8 h-28 w-28 rounded-full border border-gold-400/30" aria-hidden="true"></span>
        <span class="pointer-events-none absolute inset-x-0 bottom-0 h-0.5 bg-gradient-to-r from-gold-400 via-gold-300/60 to-transparent" aria-hidden="true"></span>
        <div class="relative flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
            <div class="flex min-w-0 items-center gap-4">
                @if ($icon)
                    <span class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gold-400 text-navy-950 shadow-sm sm:flex" aria-hidden="true">
                        <x-ui.icon :name="$icon" class="h-6 w-6" />
                    </span>
                @endif
                <div class="min-w-0">
                    @if ($breadcrumbs !== [])
                        <nav aria-label="Breadcrumb" class="mb-1">
                            <ol class="flex flex-wrap items-center gap-1 text-xs text-navy-200 dark:text-ink-subtle">
                                @foreach ($breadcrumbs as $label => $url)
                                    <li class="flex items-center gap-1">
                                        @if (! $loop->first)
                                            <x-ui.icon name="chevron-right" class="h-3 w-3 text-gold-400/70" />
                                        @endif
                                        @if ($url)
                                            <a href="{{ $url }}" class="hover:text-white hover:underline dark:hover:text-ink">{{ $label }}</a>
                                        @elseif ($loop->last)
                                            <span aria-current="page" class="font-medium text-gold-300">{{ $label }}</span>
                                        @else
                                            <span>{{ $label }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </nav>
                    @endif
                    <h2 class="text-xl font-semibold tracking-tight text-white dark:text-ink">{{ $title }}</h2>
                    @if ($description)
                        <p class="mt-0.5 text-sm text-navy-200 dark:text-ink-subtle">{{ $description }}</p>
                    @endif
                </div>
            </div>
            @if (trim($slot) !== '')
                <div class="relative flex flex-wrap items-center gap-2">{{ $slot }}</div>
            @endif
        </div>
    </div>
@else
    <div {{ $attributes->merge(['class' => 'flex flex-wrap items-end justify-between gap-x-6 gap-y-3']) }}>
        <div class="min-w-0">
            @if ($breadcrumbs !== [])
                <nav aria-label="Breadcrumb" class="mb-1.5">
                    <ol class="flex flex-wrap items-center gap-1 text-xs text-ink-subtle">
                        @foreach ($breadcrumbs as $label => $url)
                            <li class="flex items-center gap-1">
                                @if (! $loop->first)
                                    <x-ui.icon name="chevron-right" class="h-3 w-3" />
                                @endif
                                @if ($url)
                                    <a href="{{ $url }}" class="hover:text-ink hover:underline">{{ $label }}</a>
                                @else
                                    <span aria-current="page" class="text-ink-muted">{{ $label }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </nav>
            @endif
            <h2 class="text-xl font-semibold tracking-tight text-ink">{{ $title }}</h2>
            @if ($description)
                <p class="mt-0.5 text-sm text-ink-subtle">{{ $description }}</p>
            @endif
        </div>
        @if (trim($slot) !== '')
            <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
        @endif
    </div>
@endif
