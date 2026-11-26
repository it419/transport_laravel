@props(['text', 'position' => 'top', 'align' => 'center'])
{{-- Short help on hover and keyboard focus. Wrap the element: <x-ui.tooltip text="Includes late arrivals">…</x-ui.tooltip> --}}
<span {{ $attributes->merge(['class' => 'group/tip relative inline-flex']) }}>
    {{ $slot }}
    <span role="tooltip" @class([
        'pointer-events-none absolute z-40 hidden w-max max-w-[min(18rem,calc(100vw-2rem))] text-left leading-relaxed whitespace-normal rounded-md bg-navy-950 px-2 py-1 text-xs font-normal text-white shadow-lg group-hover/tip:block group-focus-within/tip:block dark:bg-zinc-100 dark:text-zinc-900',
        'left-1/2 -translate-x-1/2' => $align === 'center',
        '-left-1' => $align === 'start',
        'bottom-full mb-1.5' => $position === 'top',
        'top-full mt-1.5' => $position !== 'top',
    ])>{{ $text }}</span>
</span>
