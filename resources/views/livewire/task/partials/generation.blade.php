{{-- CI3 task_reassignment_badge_html: the 2nd or 3rd time a task is given (generation 1, or 2 and above). --}}
@php $generation = min((int) $generation, \App\Services\Task\TaskAccess::FINAL_GENERATION); @endphp
@if ($generation >= 1)
    <x-ui.badge tone="warning">Assigned {{ $generation === 1 ? '2nd' : '3rd' }} time</x-ui.badge>
@endif
