@props(['management', 'tile', 'pinned' => false, 'compact' => false, 'testid' => null, 'search' => null, 'starClass' => ''])
@php($key = (string) $management['key'])
{{--
    A management on Home: a button that opens its sheet (pages and figure, homeLauncher in resources/js/app.js) without
    leaving Home, and the star. Attributes (wire:key, x-show, data-testid) go on the wrapper.
--}}
<div {{ $attributes->merge(['class' => 'relative']) }}>
    <button type="button" @if ($testid) data-testid="{{ $testid }}" @endif @if ($search !== null) data-search="{{ $search }}" @endif
            @click="show(@js($key), $el)" :aria-expanded="open === @js($key)" aria-haspopup="dialog"
            @class([
                'group flex w-full items-center gap-2.5 pr-10 text-left ring-1 ring-line-strong transition hover:ring-gold-400/70',
                'rounded-lg p-2 hover:bg-surface-muted' => $compact,
                'rounded-xl bg-surface p-2.5 shadow-[0_1px_3px_rgb(15_23_42/0.08)] hover:-translate-y-0.5 hover:shadow-[0_4px_12px_-2px_rgb(15_23_42/0.14)]' => ! $compact,
            ])>
        <span @class(['flex shrink-0 items-center justify-center', $tile, 'h-8 w-8 rounded-md' => $compact, 'h-9 w-9 rounded-lg' => ! $compact])><x-ui.icon :name="$management['icon']" class="h-4 w-4" /></span>
        <span class="min-w-0 flex-1">
            <span @class(['text-sm font-medium leading-snug text-ink', 'block truncate' => $compact, 'line-clamp-2' => ! $compact]) title="{{ $management['label'] }}">{{ $management['label'] }}</span>
            <span class="mt-0.5 block truncate text-xs text-ink-muted">{{ $slot }}</span>
        </span>
    </button>
    <x-shell.pin-button :module="$key" :label="$management['label']" :pinned="$pinned" class="absolute right-1.5 top-1/2 -translate-y-1/2 {{ $starClass }}" />
</div>
