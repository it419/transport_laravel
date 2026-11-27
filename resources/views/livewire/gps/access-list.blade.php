<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'GPS access' => null]" title="GPS access"
                      description="Who sees vehicles on the GPS pages besides admins: every vehicle, or only the vehicles listed. Everyone else sees none.">
        @if ($canAdd)
            <x-ui.button icon="shield-check" :href="route('gps.access.create')">Give GPS access</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Staff member</th>
                <th scope="col">Employee ID</th>
                <th scope="col">Sees</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr wire:key="gps-access-{{ $row->staff_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $loop->iteration }}</td>
                    <td class="font-medium">
                        {{ trim($row->first_name.' '.$row->last_name) }}
                        @if ((int) $row->status !== 1)
                            <x-ui.badge tone="neutral" class="ml-1">Inactive staff</x-ui.badge>
                        @endif
                    </td>
                    <td class="text-ink-muted">{{ $row->employee_id ?: '—' }}</td>
                    <td>
                        @if ((int) $row->full_access > 0)
                            <x-ui.badge tone="success" dot>All vehicles</x-ui.badge>
                        @else
                            {{ (int) $row->vehicle_count }} {{ (int) $row->vehicle_count === 1 ? 'vehicle' : 'vehicles' }}
                        @endif
                    </td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canEdit || $canRemove)
                            <x-ui.dropdown>
                                @if ($canEdit)
                                    <x-ui.dropdown-item icon="wrench" :href="route('gps.access.edit', $row->staff_id)">Edit</x-ui.dropdown-item>
                                @endif
                                @if ($canRemove)
                                    <x-ui.dropdown-item icon="x-circle" danger wire:click="confirmRemove({{ $row->staff_id }})">Remove access</x-ui.dropdown-item>
                                @endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-ui.empty-state icon="shield-check" title="Only admins see GPS vehicles">Give a staff member access to every vehicle or to a list.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    @if ($canRemove)
        <x-ui.confirm name="gps-access-remove" title="Remove GPS access?" confirm="Remove" tone="danger" wire:click="remove">
            @if ($pending)
                <strong class="text-ink">{{ trim($pending->first_name.' '.$pending->last_name) }}</strong> will no longer see any vehicle on the GPS pages, here and in the old system.
            @endif
        </x-ui.confirm>
    @endif
</div>
