@props(['points', 'caption', 'height' => 'h-44'])
{{--
    One series over time as columns: one hue, 4px rounded tops on a shared baseline, recessive axis.
    Only the latest value is labelled directly; every column has a tooltip; a hidden table carries the data.
    points: list of ['label' => 'Oct', 'value' => 123.0, 'display' => '₹4.57 Cr', 'hint' => 'October 2026'].
--}}
@php($max = max(array_column($points, 'value') ?: [0]) ?: 1)
<figure {{ $attributes }}>
    <div class="relative flex {{ $height }} items-end gap-1.5 border-b border-line sm:gap-2" aria-hidden="true">
        {{-- Quiet guide lines at 50% and 100% --}}
        <div class="pointer-events-none absolute inset-x-0 top-0 border-t border-dashed border-line"></div>
        <div class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-dashed border-line"></div>

        @foreach ($points as $point)
            @php($last = $loop->last)
            <div class="group relative flex h-full flex-1 flex-col items-center justify-end">
                @if ($last)
                    <span class="mb-1 whitespace-nowrap text-xs font-bold tabular-nums text-ink">{{ $point['display'] }}</span>
                @endif
                <div @class([
                        'w-full max-w-10 origin-bottom rounded-t-[4px] transition-[filter] animate-grow-y group-hover:brightness-110',
                        'bg-primary-600 dark:bg-gold-400 dark:shadow-[0_0_16px_rgb(231_170_58/0.35)]' => $last,
                        'bg-primary-300 dark:bg-gold-400/15 dark:shadow-[inset_0_2px_0_rgb(231_170_58/0.75)]' => ! $last,
                     ])
                     style="height: {{ $point['value'] > 0 ? max(2, round($point['value'] / $max * 100, 1)) : 0 }}%; animation-delay: {{ 250 + $loop->index * 45 }}ms"></div>
                {{-- Tooltip --}}
                <div class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-lg bg-navy-950 px-2.5 py-1.5 text-center text-xs text-white shadow-lg group-hover:block dark:bg-zinc-100 dark:text-zinc-900">
                    <div class="font-semibold tabular-nums">{{ $point['display'] }}</div>
                    <div class="text-[11px] opacity-75">{{ $point['hint'] ?? $point['label'] }}</div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="mt-1.5 flex gap-1.5 sm:gap-2" aria-hidden="true">
        @foreach ($points as $point)
            <span class="flex-1 truncate text-center text-[11px] text-ink-subtle">{{ $point['label'] }}</span>
        @endforeach
    </div>
    {{-- Data for screen readers. Hide a wrapper: a table <caption> renders outside the table box, so .sr-only on the table leaves it visible (Firefox). --}}
    <div class="sr-only">
        <table>
            <caption>{{ $caption }}</caption>
            <tbody>
                @foreach ($points as $point)
                    <tr><th scope="row">{{ $point['hint'] ?? $point['label'] }}</th><td>{{ $point['display'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</figure>
