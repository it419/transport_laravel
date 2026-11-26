@props(['label', 'value', 'icon' => null, 'href' => null])
{{--
    A headline number. The optional default slot is one line of real supporting data (never invented),
    e.g. "966 on the road · 06-10-2026". With href the whole tile is a link.
--}}
@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'group flex flex-col gap-2 rounded-lg border border-line bg-surface p-4'.($href ? ' transition-colors hover:border-line-strong' : '')]) }}>
    <div class="flex items-center justify-between gap-2">
        <span class="text-[13px] font-medium text-ink-subtle">{{ $label }}</span>
        @if ($icon)
            <x-ui.icon :name="$icon" class="h-4 w-4 text-ink-subtle" />
        @endif
    </div>
    <div class="text-2xl font-semibold tracking-tight text-ink tabular-nums">{{ $value }}</div>
    @if (trim($slot) !== '')
        <div class="flex items-center gap-1.5 text-xs text-ink-subtle">{{ $slot }}</div>
    @endif
</{{ $tag }}>
