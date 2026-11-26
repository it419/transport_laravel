@props(['title' => null, 'meta' => null, 'icon' => null, 'info' => null, 'flush' => false, 'bodyClass' => ''])
{{--
    A white panel with a hairline border. "meta" is grey text on the right of the header; "actions" a named slot
    beside it; "footer" an optional named slot. "info" puts the card's rule (how a figure is counted) in an ⓘ tooltip
    next to the title instead of a footnote. "bodyClass" adds classes to the body (e.g. "flex flex-col" to let a chart fill it).
--}}
<section {{ $attributes->merge(['class' => 'flex flex-col overflow-hidden rounded-lg border border-line bg-surface shadow-card']) }}>
    @if ($title)
        <header class="flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-line px-4 py-2.5">
            <h3 class="flex items-center gap-2 text-sm font-semibold text-ink">
                @if ($icon)
                    <x-ui.icon :name="$icon" class="h-4 w-4 text-ink-subtle" />
                @endif
                {{ $title }}
                @if ($info)
                    <x-ui.tooltip :text="$info" position="bottom" align="start" class="font-normal">
                        <button type="button" class="rounded text-ink-subtle hover:text-ink" aria-label="How this is counted"><x-ui.icon name="info" class="h-3.5 w-3.5" /></button>
                    </x-ui.tooltip>
                @endif
            </h3>
            <div class="flex items-center gap-3">
                @if ($meta)
                    <span class="text-xs text-ink-subtle">{{ $meta }}</span>
                @endif
                {{ $actions ?? '' }}
            </div>
        </header>
    @endif
    <div @class(['flex-1', 'p-4' => ! $flush, $bodyClass])>
        {{ $slot }}
    </div>
    @isset($footer)
        <footer class="border-t border-line bg-surface-muted px-4 py-2.5 text-xs text-ink-subtle">{{ $footer }}</footer>
    @endisset
</section>
