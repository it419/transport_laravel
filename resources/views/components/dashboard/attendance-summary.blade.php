@props(['attendance'])
{{--
    Staff attendance on one day, compact: present / absent / rate / marked, one segmented bar of the groups,
    and the raw CI3 statuses in a details list. Off = holiday or weekly off (not counted in the rate);
    the card states that rule in its info tooltip.
--}}
@php
    $g = $attendance['groups'];
    $segments = [
        ['Present', $g['present'], 'bg-emerald-500 dark:bg-emerald-500/75'],
        ['Half day', $g['half_day'], 'bg-emerald-300 dark:bg-emerald-700'],
        ['Leave', $g['leave'], 'bg-primary-400'],
        ['Absent', $g['absent'], 'bg-red-500 dark:bg-red-500/75'],
        ['Off', $g['off'], 'bg-slate-300 dark:bg-slate-600'],
        ['Other', $g['other'], 'bg-slate-400'],
    ];
    $total = max(1, $attendance['total']);
@endphp
<div class="grid grid-cols-2 gap-px overflow-hidden rounded-md border border-line bg-line sm:grid-cols-4">
    @foreach ([
        ['Present', number_format($g['present']), 'text-emerald-700 dark:text-emerald-300'],
        ['Absent', number_format($g['absent']), 'text-red-700 dark:text-red-300'],
        ['Present rate', $attendance['present_rate'] === null ? '—' : rtrim(rtrim(number_format($attendance['present_rate'], 1), '0'), '.').'%', 'text-ink'],
        ['Marked', number_format($attendance['total']), 'text-ink'],
    ] as [$label, $value, $tone])
        <div class="bg-surface px-3 py-2.5">
            <div class="text-xs font-medium text-ink-subtle">{{ $label }}</div>
            <div class="mt-0.5 text-lg font-semibold tabular-nums {{ $tone }}">{{ $value }}</div>
        </div>
    @endforeach
</div>

<div class="mt-4 flex h-2 origin-left gap-0.5 overflow-hidden rounded-full animate-grow-x [animation-delay:450ms]" role="img" aria-label="Attendance split: {{ collect($segments)->filter(fn ($s) => $s[1] > 0)->map(fn ($s) => $s[0].' '.$s[1])->implode(', ') }}">
    @foreach ($segments as [$label, $count, $color])
        @if ($count > 0)
            <span class="{{ $color }} h-full" style="width: {{ $count / $total * 100 }}%" title="{{ $label }}: {{ number_format($count) }}"></span>
        @endif
    @endforeach
</div>
<ul class="mt-2.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-muted">
    @foreach ($segments as [$label, $count, $color])
        @if ($count > 0)
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm {{ $color }}" aria-hidden="true"></span>{{ $label }} <span class="font-semibold tabular-nums text-ink">{{ number_format($count) }}</span></li>
        @endif
    @endforeach
</ul>

<details class="group mt-3 border-t border-line pt-2.5">
    <summary class="flex cursor-pointer list-none items-center gap-1 text-xs font-medium text-ink-subtle hover:text-ink [&::-webkit-details-marker]:hidden">
        <x-ui.icon name="chevron-right" class="h-3.5 w-3.5 transition-transform group-open:rotate-90" />
        All {{ count($attendance['statuses']) }} statuses
    </summary>
    <ul class="mt-2 grid gap-x-6 gap-y-1 text-xs sm:grid-cols-2">
        @foreach ($attendance['statuses'] as $status => $count)
            <li class="flex justify-between gap-3"><span class="truncate text-ink-muted">{{ $status }}</span><span class="font-semibold tabular-nums text-ink">{{ number_format($count) }}</span></li>
        @endforeach
    </ul>
</details>
