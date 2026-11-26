<div class="space-y-6" x-data="homeLauncher" @keydown.escape.window="close()">
    {{-- Every management for its sheet (HomePage::modules): a block opens it on Home, never a page of pages --}}
    <script type="application/json" id="home-modules" x-ref="modules">{!! json_encode(['m' => $modules], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>

    {{-- Bento: blocks of different sizes. Navy blocks; the most urgent figure is gold; the Dashboard block is light. --}}
    {{-- Sizes from HomePage::bento(), so the grid has no holes --}}
    <section aria-label="Today" class="grid grid-flow-dense auto-rows-[minmax(6.5rem,auto)] grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div data-testid="block-welcome" class="relative flex flex-col justify-between gap-3 overflow-hidden rounded-2xl bg-navy-950 p-5 text-white shadow-card ring-1 ring-navy-800 row-span-2 sm:col-span-2 dark:bg-surface dark:ring-line">
            <span class="pointer-events-none absolute -right-16 -top-16 h-52 w-52 rounded-full border border-gold-400/15" aria-hidden="true"></span>
            <span class="pointer-events-none absolute -right-6 -top-6 h-28 w-28 rounded-full border border-gold-400/30" aria-hidden="true"></span>
            <div class="relative">
                <p class="text-sm text-navy-300">{{ $user->roleLabel() }} · {{ now()->format('l, j F') }}</p>
                <p class="mt-1 text-2xl font-semibold tracking-tight">{{ $greeting }}, {{ $user->first_name }}</p>
                @unless ($blocked)
                    <p class="mt-1 text-sm text-navy-200">{{ $managementCount }} {{ $managementCount === 1 ? 'management' : 'managements' }} · {{ $pageCount }} {{ $pageCount === 1 ? 'page' : 'pages' }} you can open</p>
                @endunless
            </div>
            @if ($myCalls > 0)
                <a href="{{ route('telecalling.index', ['mine' => 1]) }}" class="relative inline-flex w-fit items-center gap-2 rounded-lg bg-gold-400 px-3 py-1.5 text-sm font-medium text-navy-950 hover:bg-gold-300">
                    <x-ui.icon name="phone" class="h-4 w-4" />{{ $myCalls }} open {{ $myCalls === 1 ? 'call' : 'calls' }} assigned to you
                </a>
            @endif
            {{-- Jump to an area below --}}
            @if (count($areas) > 1)
                <nav aria-label="Areas" class="relative flex flex-wrap gap-1.5">
                    @foreach ($areas as $area)
                        <a href="#area-{{ $area['key'] }}" class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-xs text-navy-100 ring-1 ring-white/10 hover:bg-white/15">
                            <span class="h-1.5 w-1.5 rounded-full {{ \App\Shell\MenuArea::tone($area['key'])['dot'] }}" aria-hidden="true"></span>{{ $area['label'] }}
                            <span class="tabular-nums text-navy-300">{{ count($area['managements']) }}</span>
                        </a>
                    @endforeach
                </nav>
            @endif
            <button type="button" @click="$dispatch('open-search')"
                    class="relative flex w-full max-w-sm items-center gap-2 rounded-lg bg-white/10 px-3 py-2 text-sm text-navy-100 ring-1 ring-white/15 hover:bg-white/15">
                <x-ui.icon name="search" class="h-4 w-4" /><span class="flex-1 text-left">Find any page</span>
                <kbd class="rounded border border-white/20 px-1 text-[11px]">Ctrl K</kbd>
            </button>
        </div>

        @foreach ($tiles as $i => $tile)
            <a href="{{ $tile['figure']['url'] }}" wire:key="f-{{ $tile['management']['key'] }}" data-testid="figure-{{ $tile['management']['key'] }}" @if ($i === $accent) data-accent @endif
               @class([
                   'group flex flex-col justify-between rounded-2xl p-4 shadow-card transition hover:-translate-y-0.5',
                   $bento['first'] => $i === 0 && $bento['first'] !== '',
                   'bg-gold-400 text-navy-950 lg:row-span-2' => $i === $accent,
                   'bg-navy-900 text-white ring-1 ring-navy-800 hover:ring-gold-400/60 dark:bg-surface dark:ring-line' => $i !== $accent,
               ])>
                <span class="flex items-center justify-between gap-2 text-sm font-medium">
                    <span class="truncate">{{ $tile['management']['label'] }}</span><x-ui.icon :name="$tile['management']['icon']" class="h-4 w-4 shrink-0 opacity-70" />
                </span>
                <span class="flex items-end justify-between gap-2">
                    <span class="min-w-0">
                        <span @class(['block font-semibold tabular-nums leading-none tracking-tight', 'text-5xl' => $i === $accent, 'text-3xl' => $i !== $accent])>{{ number_format($tile['figure']['value']) }}</span>
                        <span class="mt-1 block text-sm opacity-80">{{ $tile['figure']['label'] }}</span>
                    </span>
                    <span @class(['flex h-7 w-7 shrink-0 items-center justify-center rounded-full transition group-hover:translate-x-0.5', 'bg-navy-950/10' => $i === $accent, 'bg-white/10' => $i !== $accent]) aria-hidden="true"><x-ui.icon name="arrow-right" class="h-3.5 w-3.5" /></span>
                </span>
            </a>
        @endforeach

        <a href="{{ route('dashboard') }}" data-testid="block-dashboard"
           class="{{ $bento['dashboard'] }} group flex flex-col justify-between gap-2 rounded-2xl bg-surface p-4 text-ink shadow-card ring-1 ring-line transition hover:-translate-y-0.5 hover:ring-gold-400/60 dark:bg-surface-muted">
            <span class="flex items-center justify-between gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gold-100 text-gold-700 dark:bg-gold-400/15 dark:text-gold-300"><x-ui.icon name="layout-dashboard" class="h-4 w-4" /></span>
                <x-ui.icon name="arrow-right" class="h-4 w-4 shrink-0 text-ink-subtle transition group-hover:translate-x-0.5" />
            </span>
            {{-- The chart cards it holds for this role (App\Livewire\Home::SECTIONS) --}}
            <span>
                <span class="block font-semibold">Dashboard</span>
                <span class="mt-0.5 line-clamp-2 text-sm text-ink-muted">{{ implode(' · ', $charts) }}</span>
            </span>
        </a>
    </section>

    @if ($blocked)
        <x-ui.alert tone="danger">You are not authorised to access this page.</x-ui.alert>
    @elseif ($areas === [])
        <x-ui.empty-state icon="folder" title="No managements are given to your role yet.">Ask the administrator to give your role the managements you work in.</x-ui.empty-state>
    @else
        {{-- Favourites (starred, App\Shell\ModuleUsage) and Most visited (opened at least twice in 30 days, favourites left out) --}}
        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ([
                ['id' => 'favourites', 'title' => 'Favourites', 'icon' => 'star', 'tone' => 'bg-gold-100 text-gold-700 dark:bg-gold-400/15 dark:text-gold-300', 'items' => $favourites, 'prefix' => 'fav', 'meta' => 'In the order you starred them', 'empty' => 'Star a management below to keep it here.'],
                ['id' => 'most-visited', 'title' => 'Most visited', 'icon' => 'chart', 'tone' => 'bg-navy-100 text-navy-700 dark:bg-navy-400/15 dark:text-navy-200', 'items' => $mostVisited, 'prefix' => 'visited', 'meta' => 'Last 30 days', 'empty' => 'The managements you open most will appear here.'],
            ] as $list)
                <section aria-labelledby="{{ $list['id'] }}-title" data-testid="{{ $list['id'] }}" class="rounded-2xl bg-surface p-3.5 shadow-card ring-1 ring-line">
                    <div class="flex items-center gap-2">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full {{ $list['tone'] }}"><x-ui.icon :name="$list['icon']" class="h-3.5 w-3.5" /></span>
                        <h2 id="{{ $list['id'] }}-title" class="text-sm font-semibold text-ink">{{ $list['title'] }}</h2>
                        @if ($list['items'] !== [])
                            <span class="text-xs tabular-nums text-ink-subtle">{{ count($list['items']) }}</span>
                        @endif
                        <span class="ml-auto text-xs text-ink-subtle">{{ $list['meta'] }}</span>
                    </div>
                    @if ($list['items'] === [])
                        <p class="mt-2.5 rounded-lg border border-dashed border-line px-3 py-2.5 text-sm text-ink-muted">{{ $list['empty'] }}</p>
                    @else
                        <div class="mt-2.5 grid gap-2 sm:grid-cols-2">
                            @foreach ($list['items'] as $module)
                                @php($figure = $figures[$module['key']] ?? null)
                                @php($pageCount = count($module['pages']))
                                <x-shell.module-block :management="$module" :tile="\App\Shell\MenuArea::tone($module['area_key'])['tile']" compact
                                                      :pinned="in_array($module['key'], $pins, true)"
                                                      wire:key="{{ $list['prefix'] }}-{{ $module['key'] }}" data-testid="{{ $list['prefix'] }}-{{ $module['key'] }}">
                                    @if (isset($module['visits']))
                                        Opened {{ $module['visits'] }} times
                                    @elseif ($figure)
                                        <span @class(['font-semibold tabular-nums', 'text-gold-700 dark:text-gold-300' => $figure['value'] > 0, 'text-ink' => $figure['value'] <= 0])>{{ number_format($figure['value']) }}</span> {{ $figure['label'] }}
                                    @else
                                        {{ $pageCount }} {{ $pageCount === 1 ? 'page' : 'pages' }}
                                    @endif
                                </x-shell.module-block>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endforeach
        </div>

        {{-- Every management, by area, as light blocks with the area's colour. The filter matches names and page names. --}}
        <div x-data="{ q: '', hit(s) { return s.includes(this.q.trim().toLowerCase()) }, any(el) { return [...el.querySelectorAll('[data-search]')].some(e => this.hit(e.dataset.search)) } }" class="space-y-5">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-lg font-semibold tracking-tight text-ink">Managements</h2>
                <label class="relative ml-auto w-full sm:w-80">
                    <span class="sr-only">Filter managements</span>
                    <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-subtle" />
                    <input type="search" x-model="q" data-testid="filter-managements" placeholder="Filter managements or pages…" autocomplete="off"
                           class="ui-control h-10 w-full pl-9" @keydown.escape="q = ''">
                </label>
            </div>

            @foreach ($areas as $area)
                @php($tone = \App\Shell\MenuArea::tone($area['key']))
                <section aria-labelledby="area-{{ $area['key'] }}" wire:key="a-{{ $area['key'] }}" x-show="any($el)" class="scroll-mt-6">
                    <h3 id="area-{{ $area['key'] }}" class="mb-2.5 flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-ink-subtle">
                        <span class="h-2 w-2 rounded-full {{ $tone['dot'] }}" aria-hidden="true"></span>{{ $area['label'] }}
                        <span class="font-medium normal-case tracking-normal tabular-nums">{{ count($area['managements']) }}</span>
                        <span class="h-px flex-1 bg-line" aria-hidden="true"></span>
                    </h3>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                        @foreach ($area['managements'] as $management)
                            @php($figure = $figures[$management['key']] ?? null)
                            @php($pageCount = count($management['pages']))
                            @php($pinned = in_array($management['key'], $pins, true))
                            <x-shell.module-block :management="$management" :tile="$tone['tile']" :pinned="$pinned"
                                                  :testid="'block-'.$management['key']" :search="mb_strtolower(implode(' ', [$management['label'], ...array_column($management['pages'], 'label')]))"
                                                  :star-class="$pinned ? '' : 'opacity-0 group-hover/m:opacity-100 focus-visible:opacity-100 max-lg:opacity-100'"
                                                  class="group/m" wire:key="m-{{ $management['key'] }}" x-show="hit($el.querySelector('[data-search]').dataset.search)">
                                @if ($figure)
                                    <span @class(['font-semibold tabular-nums', 'text-gold-700 dark:text-gold-300' => $figure['value'] > 0, 'text-ink' => $figure['value'] <= 0])>{{ number_format($figure['value']) }}</span> {{ $figure['label'] }}
                                @else
                                    {{ $pageCount }} {{ $pageCount === 1 ? 'page' : 'pages' }}
                                @endif
                            </x-shell.module-block>
                        @endforeach
                    </div>
                </section>
            @endforeach

            <p x-show="q.trim() !== '' && ! any($root)" x-cloak class="rounded-xl bg-surface p-6 text-center text-sm text-ink-muted ring-1 ring-line">No management matches “<span x-text="q.trim()"></span>”.</p>
        </div>
    @endif
    {{-- Icons for the sheet, drawn once (<use href="#hi-…">) --}}
    <svg class="absolute h-0 w-0 overflow-hidden" aria-hidden="true">
        <defs>
            @foreach ($icons as $icon)
                <symbol id="hi-{{ $icon }}" viewBox="0 0 24 24"><x-ui.icon :name="$icon" class="h-6 w-6" /></symbol>
            @endforeach
        </defs>
    </svg>

    {{--
        The management sheet: slides in from the right (from the bottom on phones) over a blurred page. Navy header with
        the area, icon and counts; the live figure as a gold card; the pages as tiles (searchable when there are many).
        Esc, the close button or a click on the page closes it; focus is kept inside while open and returns to the block.
    --}}
    <div x-cloak x-show="open !== null" class="fixed inset-0 z-50" role="dialog" aria-modal="true" :aria-label="mod?.l" data-testid="module-sheet">
        <div x-show="open !== null" x-transition.opacity.duration.250ms data-testid="sheet-backdrop" class="absolute inset-0 bg-navy-950/50 backdrop-blur-[3px]" @click="close()"></div>
        <div x-show="open !== null" x-trap.noscroll.inert="open !== null"
             x-transition:enter="transition duration-300 ease-[cubic-bezier(0.2,0.7,0.2,1)]" x-transition:enter-start="translate-y-full opacity-60 sm:translate-x-[calc(100%+1rem)] sm:translate-y-0"
             x-transition:enter-end="translate-x-0 translate-y-0 opacity-100"
             x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-x-0 translate-y-0" x-transition:leave-end="translate-y-full sm:translate-x-[calc(100%+1rem)] sm:translate-y-0"
             class="absolute inset-x-0 bottom-0 flex max-h-[88vh] flex-col overflow-hidden rounded-t-3xl bg-canvas shadow-2xl ring-1 ring-navy-950/10 sm:inset-y-3 sm:left-auto sm:right-3 sm:max-h-none sm:w-[31rem] sm:rounded-3xl dark:ring-line">
            <template x-if="mod">
                <div class="flex min-h-0 flex-1 flex-col" :data-testid="'pages-' + open">
                    {{-- Header --}}
                    <div class="relative shrink-0 overflow-hidden bg-navy-950 px-6 pb-6 pt-5 text-white dark:bg-surface">
                        <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full border border-gold-400/15" aria-hidden="true"></span>
                        <span class="pointer-events-none absolute -right-4 -top-8 h-28 w-28 rounded-full border border-gold-400/30" aria-hidden="true"></span>
                        <span class="pointer-events-none absolute -bottom-24 -left-10 h-48 w-48 rounded-full bg-gold-400/10 blur-2xl" aria-hidden="true"></span>
                        <div class="relative flex items-center justify-between gap-3">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-xs text-navy-100 ring-1 ring-white/10">
                                <span class="h-1.5 w-1.5 rounded-full" :class="mod.d" aria-hidden="true"></span><span x-text="mod.a"></span>
                            </span>
                            <button type="button" @click="close()" class="flex h-8 w-8 items-center justify-center rounded-full bg-white/10 text-navy-100 ring-1 ring-white/10 transition hover:bg-white/20 hover:text-white" aria-label="Close">
                                <x-ui.icon name="x" class="h-4 w-4" />
                            </button>
                        </div>
                        <div class="relative mt-5 flex items-center gap-4">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-gold-400 text-navy-950 shadow-[0_8px_24px_-8px_rgb(231_170_58/0.6)]">
                                <svg class="h-6 w-6" aria-hidden="true"><use :href="'#hi-' + mod.i"></use></svg>
                            </span>
                            <div class="min-w-0">
                                <h2 class="text-xl font-semibold leading-tight tracking-tight" x-text="mod.l"></h2>
                                <p class="mt-1 text-sm text-navy-200">
                                    <span x-text="mod.p.length + (mod.p.length === 1 ? ' page' : ' pages')"></span>
                                    <template x-if="ported > 0"><span> · <span x-text="ported"></span> in this app</span></template>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="scrollbar-thin min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-5">
                        {{-- The live figure --}}
                        <template x-if="mod.f">
                            <a :href="mod.f.u" class="group flex items-end justify-between gap-3 rounded-2xl p-4 transition hover:-translate-y-0.5"
                               :class="mod.f.hot ? 'bg-gold-400 text-navy-950' : 'bg-navy-900 text-white dark:bg-surface-muted'">
                                <span>
                                    <span class="block text-xs font-medium uppercase tracking-wider opacity-70">Right now</span>
                                    <span class="mt-1 block text-4xl font-semibold leading-none tracking-tight tabular-nums" x-text="mod.f.v"></span>
                                    <span class="mt-1.5 block text-sm opacity-80" x-text="mod.f.l"></span>
                                </span>
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full transition group-hover:translate-x-0.5" :class="mod.f.hot ? 'bg-navy-950/10' : 'bg-white/10'" aria-hidden="true"><x-ui.icon name="arrow-right" class="h-4 w-4" /></span>
                            </a>
                        </template>

                        {{-- Search within the pages --}}
                        <template x-if="mod.p.length > 6">
                            <label class="relative block">
                                <span class="sr-only">Search the pages of this management</span>
                                <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-subtle" />
                                <input type="search" x-model="q" placeholder="Search these pages…" autocomplete="off"
                                       class="h-11 w-full rounded-2xl border-0 bg-surface pl-10 pr-3 text-sm text-ink shadow-soft ring-1 ring-line placeholder:text-ink-subtle focus:ring-2 focus:ring-gold-400 focus:outline-none">
                            </label>
                        </template>

                        {{-- The pages --}}
                        <div class="grid grid-cols-2 gap-2.5">
                            <template x-for="(page, i) in list" :key="page.u">
                                <a :href="page.u" class="group relative flex min-h-[5.25rem] animate-fade-up flex-col justify-between gap-3 rounded-2xl bg-surface p-3.5 shadow-[0_1px_3px_rgb(15_23_42/0.08)] ring-1 ring-line-strong transition hover:-translate-y-0.5 hover:shadow-[0_4px_12px_-2px_rgb(15_23_42/0.14)] hover:ring-gold-400/70"
                                   :style="'animation-delay: ' + Math.min(i, 14) * 25 + 'ms; animation-duration: 0.45s'">
                                    <span class="flex items-start justify-between gap-2">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl" :class="mod.t"><svg class="h-4 w-4" aria-hidden="true"><use :href="'#hi-' + mod.i"></use></svg></span>
                                        <x-ui.icon name="arrow-up-right" class="h-4 w-4 text-ink-subtle opacity-0 transition group-hover:opacity-100" />
                                    </span>
                                    <span>
                                        <span class="line-clamp-2 text-sm font-medium leading-snug text-ink" x-text="page.l"></span>
                                        <span x-show="! page.p" class="mt-1.5 inline-flex items-center rounded-full bg-surface-muted px-2 py-0.5 text-[11px] font-medium text-ink-subtle ring-1 ring-line">Old system</span>
                                    </span>
                                </a>
                            </template>
                        </div>
                        <p x-show="list.length === 0" class="rounded-2xl border border-dashed border-line px-4 py-6 text-center text-sm text-ink-muted">No page matches “<span x-text="q.trim()"></span>”.</p>
                    </div>

                    <div class="hidden shrink-0 items-center border-t border-line px-6 py-3 text-xs text-ink-subtle sm:flex">
                        <span><kbd class="rounded border border-line bg-surface px-1.5 py-0.5 font-sans text-[11px] font-medium">Esc</kbd> to close</span>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
