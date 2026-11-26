@props(['nav', 'user', 'collapsed' => false])
@php
    $initials = mb_strtoupper(mb_substr(trim((string) $user->first_name), 0, 1).mb_substr(trim((string) $user->last_name), 0, 1));
    $role = $user->roleLabel();
    $home = collect($nav['areas'])->firstWhere('key', 'home');
    $areas = collect($nav['areas'])->reject(fn ($a) => $a['key'] === 'home')->values();
    // A group with one page of the same name is shown as a plain link.
    $isSingle = fn (array $g) => count($g['items']) === 1 && $g['items'][0]['label'] === $g['label'];
    // A module holding the ported (Laravel) page you are on starts open.
    $here = url()->current();
    $isHere = fn (array $g) => collect($g['items'])->contains(fn ($i) => ($i['ported'] ?? false) && ($i['url'] === $here || str_starts_with($here, $i['url'].'/')));
    // Each area has its own colour (App\Shell\MenuArea::TONES), so it can be found at a glance.
    $tile = fn (string $key) => \App\Shell\MenuArea::tone($key)['tile'];
@endphp
{{--
    The sidebar. Navy brand band with the logo on top. Expanded: one level of nesting only; area names are headings
    (with the area's colour) and each module expands to its pages, one module open at a time. Collapsed (large
    screens): a strip of coloured area tiles; hovering or focusing one opens a flyout built from the nav-data JSON
    ($store.nav), so its links are not repeated in the HTML. Small screens: a drawer.
    Classes sb-row / sb-sub / sb-page / sb-tile / sb-label live in resources/css/app.css.
--}}
<aside class="sb-scope group/sb fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-line bg-sidebar transition-[transform,width] duration-200 ease-out max-lg:-translate-x-full max-lg:shadow-2xl max-lg:data-[open=true]:translate-x-0 lg:sticky lg:top-0 lg:z-30 lg:h-screen lg:w-64 lg:data-[collapsed=true]:w-16"
       data-collapsed="{{ $collapsed ? 'true' : 'false' }}" :data-open="drawer" :data-collapsed="collapsed" aria-label="Sidebar"
       x-data="sidebarSearch" x-effect="if (collapsed && window.matchMedia('(min-width: 1024px)').matches) clear()">

    {{-- Brand band: the logo is gold artwork made for a dark background --}}
    <div class="flex h-[4.5rem] shrink-0 items-center gap-2 bg-navy-950 px-4 dark:bg-canvas shadow-[inset_0_-2px_0_var(--color-gold-500)] lg:group-data-[collapsed=true]/sb:justify-center lg:group-data-[collapsed=true]/sb:px-0">
        <a href="{{ route('home') }}" class="flex min-w-0 flex-1 flex-col justify-center lg:group-data-[collapsed=true]/sb:flex-none" title="Transport · Home">
            <img src="{{ asset('images/logo.png') }}" alt="Kalgidhar Society" class="sb-label h-8 w-auto self-start">
            <span class="sb-label mt-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-navy-300">Transport</span>
            {{-- Collapsed: only the emblem (the left part of the logo) --}}
            <span class="hidden h-9 w-9 items-center justify-start overflow-hidden lg:group-data-[collapsed=true]/sb:flex">
                <img src="{{ asset('images/logo.png') }}" alt="" class="ml-1 h-7 w-auto max-w-none">
            </span>
        </a>
        <button type="button" class="sb-label hidden h-7 w-7 items-center justify-center rounded-md text-navy-300 hover:bg-white/10 hover:text-white lg:flex"
                @click="toggleCollapsed()" aria-label="Collapse sidebar" title="Collapse sidebar">
            <x-ui.icon name="panel-left" class="h-4 w-4" />
        </button>
        <button type="button" class="flex h-8 w-8 items-center justify-center rounded-md text-navy-300 hover:bg-white/10 hover:text-white lg:hidden" @click="drawer = false" aria-label="Close menu">
            <x-ui.icon name="x" class="h-4 w-4" />
        </button>
    </div>

    {{-- Search: filters the sidebar itself (no pop-up). Collapsed: an icon that opens the sidebar with the cursor in it. --}}
    <div class="shrink-0 px-3 pb-1 pt-3 lg:group-data-[collapsed=true]/sb:px-2" @focus-sidebar-search.window="$nextTick(() => focusSearch())">
        <button type="button" @click="openSearch()" title="Search pages (Ctrl K)" aria-label="Search pages"
                class="sb-row hidden w-full justify-center border border-line bg-surface text-ink-subtle shadow-soft hover:border-line-strong lg:group-data-[collapsed=true]/sb:flex">
            <x-ui.icon name="search" class="h-4 w-4" />
        </button>
        <div class="relative lg:group-data-[collapsed=true]/sb:hidden">
            <x-ui.icon name="search" class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-subtle" />
            <input id="sidebar-search" x-ref="search" x-model="q" @input="active = 0" type="text" placeholder="Search pages…" aria-label="Search pages" autocomplete="off"
                   aria-controls="sidebar-results" :aria-expanded="searching" role="combobox"
                   @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go()" @keydown.escape.prevent.stop="clear()"
                   class="h-9 w-full rounded-md border border-line bg-surface pl-8 pr-14 text-[13px] text-ink shadow-soft placeholder:text-ink-subtle hover:border-line-strong focus:border-gold-400 focus:outline-none focus:ring-2 focus:ring-gold-400/30">
            <kbd x-show="! searching" class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 rounded border border-line bg-sidebar px-1 font-sans text-[11px] font-medium leading-4 text-ink-subtle">Ctrl K</kbd>
            <button x-cloak x-show="searching" type="button" @click="clear(); $refs.search.focus()" aria-label="Clear search"
                    class="absolute right-1.5 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded text-ink-subtle hover:bg-sidebar-hover hover:text-ink">
                <x-ui.icon name="x" class="h-3.5 w-3.5" />
            </button>
        </div>
    </div>

    <nav class="scrollbar-thin flex-1 overflow-y-auto px-3 pb-3 pt-1 text-[13px] lg:group-data-[collapsed=true]/sb:overflow-visible lg:group-data-[collapsed=true]/sb:px-2" aria-label="Main menu">
        {{-- While searching: the matching pages, each with its area and module, in place of the menu --}}
        <template x-if="searching">
            <div id="sidebar-results" x-ref="results" class="pt-2 lg:group-data-[collapsed=true]/sb:hidden" role="listbox" aria-label="Matching pages">
                <p class="px-2 pb-1.5 text-xs text-ink-subtle" x-text="results.length === 80 ? 'First 80 matching pages' : results.length + (results.length === 1 ? ' matching page' : ' matching pages')" x-show="results.length"></p>
                <template x-for="(page, i) in results" :key="page.url + i">
                    <a :href="page.url" role="option" :aria-selected="i === active" :data-active="i === active" @mouseenter="active = i"
                       class="flex items-start gap-2 rounded-md px-2 py-1.5"
                       :class="i === active ? 'bg-sidebar-active shadow-[inset_2px_0_0_var(--color-gold-500)]' : 'hover:bg-sidebar-hover'">
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium text-ink" x-text="page.label"></span>
                            <span class="block truncate text-[11px] text-ink-subtle" x-text="page.context"></span>
                        </span>
                        <template x-if="! page.ported"><span title="Opens in the current system"><x-ui.icon name="arrow-up-right" class="mt-0.5 h-3.5 w-3.5 text-ink-subtle" /></span></template>
                    </a>
                </template>
                <p x-show="results.length === 0" class="px-2 py-6 text-center text-xs text-ink-subtle">No page matches “<span x-text="q.trim()"></span>”.</p>
            </div>
        </template>

        <div x-show="! searching">
        {{-- Home: this app's pages, then the CI3 dashboard / incentive links --}}
        <div class="space-y-0.5 pt-1">
            @foreach ($home['links'] as $link)
                <a href="{{ $link['url'] }}" class="sb-row" title="{{ $link['label'] }}" @if ($link['active']) aria-current="page" @endif>
                    <span class="sb-tile {{ $tile('home') }}"><x-ui.icon :name="$link['icon']" class="h-3.5 w-3.5" /></span>
                    <span class="sb-label">{{ $link['label'] }}</span>
                </a>
            @endforeach
            @foreach ($home['groups'] as $group)
                @foreach ($group['items'] as $item)
                    <a href="{{ $item['url'] }}" class="sb-row" title="{{ $item['label'] }} (current system)">
                        <span class="sb-tile {{ $tile('more') }}"><x-ui.icon :name="$group['icon']" class="h-3.5 w-3.5" /></span>
                        <span class="sb-label flex-1 truncate">{{ $item['label'] }}</span>
                        <x-ui.icon name="arrow-up-right" class="sb-label h-3.5 w-3.5 text-ink-subtle" />
                    </a>
                @endforeach
            @endforeach
        </div>

        {{--
            Modules: one level only. Area names are headings; each module expands to its pages.
            details[name] makes it an accordion (opening one module closes the other). Pages are drawn from
            $store.nav when a module opens, so the ~300 links are not all printed in the HTML.
        --}}
        @foreach ($areas as $area)
            @php
                $isCurrent = $nav['current'] === $area['key'];
                $tone = $tile($area['key']);
                $dot = \App\Shell\MenuArea::tone($area['key'])['dot'];
            @endphp
            <div class="relative" x-data="{ fly: false }"
                 @mouseenter="fly = collapsed" @mouseleave="fly = false"
                 @focusin="fly = collapsed" @focusout="if (! $el.contains($event.relatedTarget)) fly = false"
                 @keydown.escape="fly = false">
                {{-- Expanded --}}
                <div class="lg:group-data-[collapsed=true]/sb:hidden">
                    <p class="mb-1.5 mt-5 flex items-center gap-2 px-2 text-xs font-semibold uppercase tracking-wider text-ink-subtle">
                        <span class="h-1.5 w-1.5 rounded-full {{ $dot }}" aria-hidden="true"></span>{{ $area['label'] }}
                    </p>
                    <div class="space-y-0.5">
                        @foreach ($area['links'] as $link)
                            <a href="{{ $link['url'] }}" class="sb-row font-medium text-ink">
                                <span class="sb-tile {{ $tone }}"><x-ui.icon :name="$link['icon']" class="h-3.5 w-3.5" /></span>{{ $link['label'] }}
                            </a>
                        @endforeach
                        @foreach ($area['groups'] as $gi => $group)
                            @if ($isSingle($group))
                                <a href="{{ $group['items'][0]['url'] }}" class="sb-row">
                                    <span class="sb-tile {{ $tone }}"><x-ui.icon :name="$group['icon']" class="h-3.5 w-3.5" /></span>
                                    <span class="flex-1 truncate">{{ $group['label'] }}</span>
                                </a>
                            @else
                                <details name="sb-module" class="group/gd" x-data="{ o: @js($isHere($group)) }" @toggle="o = $el.open" @if ($isHere($group)) open @endif>
                                    <summary class="sb-row cursor-pointer list-none group-open/gd:bg-sidebar-active group-open/gd:font-medium group-open/gd:shadow-soft group-open/gd:text-ink [&::-webkit-details-marker]:hidden">
                                        <span class="sb-tile {{ $tone }}"><x-ui.icon :name="$group['icon']" class="h-3.5 w-3.5" /></span>
                                        <span class="flex-1 truncate" title="{{ $group['label'] }}">{{ $group['label'] }}</span>
                                        <span class="rounded-full bg-surface px-1.5 text-[11px] font-medium leading-[18px] tabular-nums text-ink-subtle ring-1 ring-line group-open/gd:hidden">{{ count($group['items']) }}</span>
                                        <x-ui.icon name="chevron-down" class="hidden h-3.5 w-3.5 text-ink-subtle group-open/gd:block" />
                                    </summary>
                                    <div class="mb-2 ml-[1.15rem] mt-0.5 border-l-2 border-line pl-[1.05rem]">
                                        <template x-if="o">
                                            <div>
                                                <template x-for="item in $store.nav.area(@js($area['key'])).g[{{ $gi }}][1]">
                                                    <a :href="$store.nav.href(item)" class="sb-page" :title="item[0]" x-text="item[0]" :aria-current="$store.nav.current(item)"></a>
                                                </template>
                                            </div>
                                        </template>
                                        @if ($group['items'] === [])
                                            <span class="block px-2 py-1 text-xs italic text-ink-subtle">No pages</span>
                                        @endif
                                    </div>
                                </details>
                            @endif
                        @endforeach
                    </div>
                </div>

                {{-- Collapsed: area tile, and a flyout built from $store.nav only while it is open --}}
                @if ($loop->first)
                    <div class="my-3 hidden border-t border-line lg:group-data-[collapsed=true]/sb:block" aria-hidden="true"></div>
                @endif
                <button type="button" class="mb-1 hidden h-10 w-full items-center justify-center rounded-md transition-colors hover:bg-sidebar-hover lg:group-data-[collapsed=true]/sb:flex {{ $isCurrent ? 'bg-sidebar-active shadow-soft' : '' }}"
                        aria-label="{{ $area['label'] }}" :aria-expanded="fly" @click="fly = ! fly">
                    <span class="flex h-8 w-8 items-center justify-center rounded-md {{ $tone }}"><x-ui.icon :name="$area['icon']" class="h-4 w-4" /></span>
                </button>
                <template x-if="fly && collapsed">
                    <div class="absolute left-full top-0 z-40 pl-2" x-data="{ a: $store.nav.area(@js($area['key'])) }">
                        <div class="scrollbar-thin max-h-[75vh] w-72 overflow-y-auto rounded-lg border border-line bg-sidebar p-2 shadow-lg">
                            <p class="flex items-center gap-2 px-2 pb-1.5 pt-1 text-[13px] font-semibold text-ink">
                                <span class="h-1.5 w-1.5 rounded-full {{ $dot }}" aria-hidden="true"></span><span x-text="a.l"></span>
                            </p>
                            <template x-for="link in a.links"><a :href="link[1]" class="sb-sub font-medium text-ink" x-text="link[0]"></a></template>
                            <template x-for="group in a.g">
                                <div>
                                    <p class="mt-2 px-2 pb-0.5 text-xs font-medium text-ink-subtle" x-text="group[0]"></p>
                                    <template x-for="item in group[1]"><a :href="$store.nav.href(item)" class="sb-page" x-text="item[0]" :aria-current="$store.nav.current(item)"></a></template>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        @endforeach
        </div>
    </nav>

    {{-- Account + theme + expand --}}
    <div class="shrink-0 border-t border-line p-2">
        <button type="button" class="mb-1 hidden h-8 w-full items-center justify-center rounded-md text-ink-subtle hover:bg-sidebar-hover hover:text-ink lg:group-data-[collapsed=true]/sb:flex"
                @click="toggleCollapsed()" aria-label="Expand sidebar" title="Expand sidebar">
            <x-ui.icon name="panel-left" class="h-4 w-4" />
        </button>
        <div class="flex items-center gap-1 lg:group-data-[collapsed=true]/sb:flex-col">
            <div class="relative min-w-0 flex-1 lg:group-data-[collapsed=true]/sb:flex-none" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
                <button type="button" @click="open = ! open" :aria-expanded="open" aria-haspopup="menu" aria-label="Account"
                        class="flex w-full items-center gap-2.5 rounded-md p-1.5 text-left transition-colors hover:bg-sidebar-hover">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-navy-900 text-xs font-semibold text-gold-300 ring-2 ring-gold-400/40 dark:bg-surface-muted" aria-hidden="true">{{ $initials }}</span>
                    <span class="sb-label min-w-0 flex-1 leading-tight">
                        <span class="block truncate text-[13px] font-medium text-ink">{{ $user->displayName() }}</span>
                        <span class="block truncate text-xs text-ink-subtle">{{ $role }}</span>
                    </span>
                    <x-ui.icon name="chevron-down" class="sb-label h-3.5 w-3.5 rotate-180 text-ink-subtle" />
                </button>
                <div x-cloak x-show="open" x-transition.origin.bottom.left role="menu"
                     class="absolute bottom-full left-0 z-50 mb-1.5 w-60 overflow-hidden rounded-lg border border-line bg-surface shadow-lg lg:group-data-[collapsed=true]/sb:bottom-0 lg:group-data-[collapsed=true]/sb:left-full lg:group-data-[collapsed=true]/sb:mb-0 lg:group-data-[collapsed=true]/sb:ml-2">
                    <div class="border-b border-line px-3.5 py-3">
                        <div class="truncate text-sm font-semibold text-ink">{{ $user->displayName() }}</div>
                        <div class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-ink-subtle">
                            <span>{{ $role }}</span>
                            @if ($user->mobile_number)
                                <span>·</span><span class="tabular-nums">{{ $user->mobile_number }}</span>
                            @endif
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" class="p-1">
                        @csrf
                        <button type="submit" role="menuitem" class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-sm text-ink-muted hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-500/10 dark:hover:text-red-300">
                            <x-ui.icon name="log-out" class="h-4 w-4" />
                            Logout
                        </button>
                    </form>
                </div>
            </div>
            <x-ui.theme-toggle class="h-8! w-8! shrink-0 rounded-md! hover:bg-sidebar-hover!" />
        </div>
    </div>
</aside>
