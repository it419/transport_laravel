{{-- A vehicle's RC number in a log, linked to its timeline when the user may open it. --}}
@if (! $number)
    <span class="text-ink-subtle">Unknown vehicle</span>
@elseif ($canTimeline && $id)
    <a href="{{ route('logs.timeline', $id) }}" class="font-medium tabular-nums text-ink hover:underline">{{ $number }}</a>
@else
    <span class="font-medium tabular-nums">{{ $number }}</span>
@endif
