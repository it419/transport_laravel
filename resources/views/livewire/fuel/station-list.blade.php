<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fuel & Billing' => null, 'Fuel Management' => route('managements.show', '51'), 'Fuel stations' => null]" title="Fuel stations"
                      description="The society's own fuel stations, their tank and opening readings. Only your academies are shown.">
        @if ($canAdd)
            <x-ui.button icon="fuel" :href="route('fuel.stations.create')">Add station</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-56" wire:model.live="academy" placeholder="All academies" :options="$academies" aria-label="Academy" />
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Station</th>
                <th scope="col">Zone · Academy</th>
                <th scope="col" class="text-right">Tank (L)</th>
                <th scope="col" class="text-right">Opening balance (L)</th>
                <th scope="col" class="text-right">Opening meter</th>
                <th scope="col">Contact</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @php $tank = \App\Queries\Fuel\FuelQuery::number($row->capacity); @endphp
                <tr wire:key="station-{{ $row->station_id }}">
                    <td class="font-medium">{{ $row->station }}</td>
                    <td class="text-ink-muted">{{ $row->zone_name ?: '—' }} · {{ $row->academy_name ?: '—' }}</td>
                    <td class="text-right tabular-nums">{{ $tank !== null ? number_format($tank) : $row->capacity }}</td>
                    <td class="text-right tabular-nums">{{ $row->opening_bal }}</td>
                    <td class="text-right tabular-nums">{{ $row->opening_meter }}</td>
                    <td class="tabular-nums">{{ $row->contact_no }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d M Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canEdit)
                            <x-ui.button size="sm" variant="secondary" :href="route('fuel.stations.edit', $row->station_id)">Edit</x-ui.button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="fuel" title="No fuel stations">Stations added appear here.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
