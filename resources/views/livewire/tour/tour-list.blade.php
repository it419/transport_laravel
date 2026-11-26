<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Special Tour/Trip' => route('managements.show', '48'), 'Tour listing' => null]" title="Special tours"
                      description="Tours and trips outside the daily routes, with their vendor and approval. Only your academies are shown.">
        <x-ui.button variant="secondary" icon="arrow-up-right" :href="route('tour.export.csv', $exportFilters)">Export CSV</x-ui.button>
        <x-ui.button variant="secondary" icon="file-text" :href="route('tour.export.report', $exportFilters)" target="_blank" rel="noopener">Printable report</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="route" :href="route('tour.create')">Add tour</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-56" wire:model.live="academy" placeholder="All academies" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-32" wire:model.live="year" placeholder="Any year" :options="$years" aria-label="Year entered" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="month" placeholder="Any month" :options="$months" aria-label="Month entered" />
            <x-ui.select class="w-full sm:w-52" wire:model.live="approval" placeholder="Any approval" :options="$approvals" aria-label="Approval" />
            <span class="text-xs text-ink-subtle">The month filter uses the date the tour was entered, with a year.</span>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Academy</th>
                <th scope="col">Type</th>
                <th scope="col">Tour</th>
                <th scope="col">Vehicle</th>
                <th scope="col" class="text-right">Km</th>
                <th scope="col">Vendor</th>
                <th scope="col" class="text-right">Amount</th>
                <th scope="col">Entered</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php $approved = (int) $row->approved === 1; @endphp
                <tr wire:key="tour-{{ $row->tour_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="font-medium">{{ $row->academy_name ?: '—' }}</td>
                    <td>
                        <div class="text-ink-muted">{{ \App\Queries\Tour\TourQuery::clean($row->type_name) ?: '—' }}</div>
                        @if ($approved)
                            <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                        @else
                            <x-ui.badge tone="warning" dot>Waiting</x-ui.badge>
                        @endif
                    </td>
                    <td>
                        <div>{{ $row->from_tour }} <span class="text-ink-subtle">→</span> {{ $row->to_tour }}</div>
                        <div class="text-xs tabular-nums text-ink-subtle">{{ \App\Queries\Tour\TourQuery::tourDate($row->from_date) }}@if ($row->to_date !== $row->from_date) – {{ \App\Queries\Tour\TourQuery::tourDate($row->to_date) }}@endif</div>
                    </td>
                    <td class="whitespace-nowrap">{{ $row->vehicle_no }}</td>
                    <td class="text-right tabular-nums">{{ $row->distance }}</td>
                    <td>
                        <div>{{ $row->vendor }}</div>
                        <div class="text-xs tabular-nums text-ink-subtle">{{ $row->vendor_account }}</div>
                    </td>
                    <td class="text-right tabular-nums">{{ \App\Queries\Tour\TourQuery::money($row->amount) }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d M Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <x-ui.dropdown>
                            @if ($canView)
                                <x-ui.dropdown-item icon="eye" :href="route('tour.show', $row->tour_id)">View</x-ui.dropdown-item>
                            @endif
                            @if ($canEdit && ! $approved)
                                <x-ui.dropdown-item icon="wrench" :href="route('tour.edit', $row->tour_id)">Edit</x-ui.dropdown-item>
                            @endif
                            @if ($canRemove && ! $approved)
                                <x-ui.dropdown-item icon="x-circle" wire:click="confirmRemove({{ $row->tour_id }})">Remove</x-ui.dropdown-item>
                            @endif
                        </x-ui.dropdown>
                    </td>
                </tr>
            @empty
                <tr><td colspan="10"><x-ui.empty-state icon="route" title="No tours found">{{ $academy || $year || $month || $approval !== '' ? 'Try another filter.' : 'Tours entered appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canRemove)
        <x-ui.confirm name="remove-tour" title="Remove this tour?" confirm="Remove" wire:click="remove">
            The tour leaves the list and the exports. Approved tours cannot be removed.
        </x-ui.confirm>
    @endif
</div>
