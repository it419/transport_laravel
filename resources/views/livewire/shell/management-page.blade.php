@php($count = count($management['pages']))
<div class="space-y-6">
    <x-ui.page-header :breadcrumbs="['Home' => route('home'), $management['label'] => null]" :title="$management['label']"
                      :description="$management['area'].' · '.$count.' '.($count === 1 ? 'page' : 'pages')">
        @if ($figure)
            <a href="{{ $figure['url'] }}" class="inline-flex items-baseline gap-2 rounded-xl bg-navy-900 px-4 py-2.5 text-white shadow-card ring-1 ring-navy-800 hover:ring-gold-400/60 dark:bg-surface dark:ring-line">
                <span class="text-2xl font-semibold tabular-nums">{{ number_format($figure['value']) }}</span>
                <span class="text-sm text-navy-200">{{ $figure['label'] }}</span>
            </a>
        @endif
    </x-ui.page-header>

    {{-- One block per page, in CI3 menu order, in the area's colour (as on Home); pages not yet ported open the old system --}}
    @php($tone = \App\Shell\MenuArea::tone($management['area_key']))
    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
        @foreach ($management['pages'] as $page)
            <a href="{{ $page['url'] }}" wire:key="p-{{ $loop->index }}" data-testid="page-block"
               class="group flex items-center gap-2.5 rounded-xl bg-surface p-2.5 shadow-[0_1px_3px_rgb(15_23_42/0.08)] ring-1 ring-line-strong transition hover:-translate-y-0.5 hover:shadow-[0_4px_12px_-2px_rgb(15_23_42/0.14)] hover:ring-gold-400/70">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg {{ $tone['tile'] }}"><x-ui.icon :name="$management['icon']" class="h-4 w-4" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium leading-snug text-ink">{{ $page['label'] }}</span>
                    @if (! $page['ported'])
                        <span class="mt-0.5 inline-flex items-center gap-1 text-xs text-ink-muted"><x-ui.icon name="arrow-up-right" class="h-3 w-3" /> old system</span>
                    @endif
                </span>
                <x-ui.icon name="chevron-right" class="h-4 w-4 shrink-0 text-ink-subtle opacity-0 transition group-hover:opacity-100" />
            </a>
        @endforeach
    </div>
</div>
