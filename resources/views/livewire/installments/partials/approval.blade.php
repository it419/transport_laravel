{{-- CI3's approval labels: 1 Approved, 0 Not Approved; 2 (unapproved) shown as Unapproved; empty (vehicle insurance rows) shows nothing. --}}
@if ((string) $approve === '1')
    <x-ui.badge tone="success" dot>Approved</x-ui.badge>
@elseif ((string) $approve === '0')
    <x-ui.badge tone="warning" dot>Not Approved</x-ui.badge>
@elseif ((string) $approve === '2')
    <x-ui.badge tone="danger" dot>Unapproved</x-ui.badge>
@endif
