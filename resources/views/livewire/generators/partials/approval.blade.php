{{-- A generator bill's two approval steps (GN1): inspector, then maintenance. --}}
<span class="inline-flex flex-wrap gap-1">
    @if ((int) $bill->approved_by_inspactor === 1)
        <x-ui.badge tone="success" dot>Inspector</x-ui.badge>
    @else
        <x-ui.badge tone="warning" dot>Waiting for inspector</x-ui.badge>
    @endif
    @if ((int) $bill->approved_by_maintenance === 1)
        <x-ui.badge tone="success" dot>Maintenance</x-ui.badge>
    @elseif ((int) $bill->approved_by_maintenance === 2)
        <x-ui.badge tone="danger" dot>Rejected</x-ui.badge>
    @elseif ((int) $bill->approved_by_inspactor === 1)
        <x-ui.badge tone="warning" dot>Waiting for maintenance</x-ui.badge>
    @endif
</span>
