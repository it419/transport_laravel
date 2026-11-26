{{-- CI3's status tags after a name in the list: (Complete) (Accepted) / (Rejected). --}}
{{ $name }}{{ (int) $status === 1 ? ' (Complete)' : '' }}{{ (int) $approval === 1 ? ' (Accepted)' : '' }}{{ (int) $approval === 2 ? ' (Rejected)' : '' }}
