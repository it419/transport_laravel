@php
    use App\Queries\StaffVan\StaffVanQuery;
    use App\Support\Name;
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Staff in Van Management' => route('managements.show', '25'), 'Staff in Van' => null]"
                      title="Staff in Van"
                      description="School staff who travel in a student van, with the van and the stoppage where they get on.">
        <x-ui.button variant="secondary" icon="file-text" :href="$report" target="_blank">Print / PDF</x-ui.button>
        <x-ui.button variant="secondary" icon="arrow-up-right" :href="$csv">Export CSV</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="bus" :href="route('staffvan.create')">Add staff in van</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-56" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-48" wire:model.live="vehicle" placeholder="Every vehicle" :options="$vehicles" aria-label="Vehicle" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Academy</th>
                <th scope="col">Staff type</th>
                <th scope="col">Staff name</th>
                <th scope="col">Vehicle</th>
                <th scope="col">Stoppage</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="sv-{{ $row->staffvan_id }}">
                    <td>
                        <span class="font-medium">{{ $row->academy ?: '—' }}</span>
                        <div class="mt-0.5">
                            @if ((int) $row->staff_approval_status === 1)
                                <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                            @else
                                <x-ui.badge tone="warning" dot>Not Approved</x-ui.badge>
                            @endif
                        </div>
                    </td>
                    <td class="whitespace-nowrap">{{ StaffVanQuery::TYPES[$row->staff_type] ?? $row->staff_type }}</td>
                    <td>
                        <span class="font-medium text-ink">{{ Name::display($row->emp_name) }}</span>
                        <div class="text-xs tabular-nums text-ink-subtle">{{ $row->employee_id }}</div>
                    </td>
                    <td class="whitespace-nowrap tabular-nums">{{ $row->rc_number ?: '—' }}</td>
                    <td>{{ $row->stoppage_name ?: '—' }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $row->added_date > '1000-01-01' ? Carbon::parse($row->added_date)->format('d-m-Y') : '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <div class="flex justify-end gap-1">
                            @if ($canView)
                                <x-ui.button size="sm" variant="secondary" :href="route('staffvan.show', $row->staffvan_id)">View</x-ui.button>
                            @endif
                            @if ($canEdit)
                                <x-ui.button size="sm" variant="secondary" :href="route('staffvan.edit', $row->staffvan_id)">Edit</x-ui.button>
                            @endif
                            @if ($canDelete)
                                <x-ui.button size="sm" variant="danger-outline" wire:click="confirmDelete({{ $row->staffvan_id }})">Remove</x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="bus" title="No staff in van found">{{ $filtered ? 'Try another academy or vehicle.' : 'Entries you add appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDelete)
        <x-ui.confirm name="staffvan-delete" title="Remove this entry?" confirm="Remove" tone="danger" wire:click="delete">
            @if ($pending)
                <strong class="text-ink">{{ Name::display($pending->emp_name) }}</strong> ({{ $pending->employee_id }}) no longer travels in {{ $pending->rc_number ?: 'this van' }}. The entry leaves every list, as in the old system.
            @endif
        </x-ui.confirm>
    @endif
</div>
