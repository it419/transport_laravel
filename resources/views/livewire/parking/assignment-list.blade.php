<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Vehicle Parking' => null, 'Parking assignments' => null]" title="Vehicle parking assignments"
                      description="The places each vehicle may park overnight. The parking status checks the vehicle's GPS position against them.">
        <x-ui.button icon="parking" :href="route('parking.assignments.create')">Assign parking</x-ui.button>
    </x-ui.page-header>

    <x-ui.with-aside>
        <x-ui.table>
            <x-slot:toolbar>
                <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search RC number…" wire:model.live.debounce.300ms="search" aria-label="Search RC number" /></div>
                <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
            </x-slot:toolbar>
            <thead>
                <tr>
                    <th scope="col" class="w-12">#</th>
                    <th scope="col">Vehicle</th>
                    <th scope="col">Type</th>
                    <th scope="col">Parking locations</th>
                    <th scope="col">Updated</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody wire:loading.class="opacity-60">
                @forelse ($rows as $row)
                    <tr wire:key="asg-{{ $row->id }}">
                        <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                        <td>
                            <a href="{{ route('parking.vehicle', $row->vehicle_id) }}" class="font-medium tabular-nums text-ink hover:underline">{{ $row->rc_number ?? '#'.$row->vehicle_id }}</a>
                            @if ($row->duplicates > 1)
                                <p><x-ui.badge tone="warning">{{ $row->duplicates }} assignments</x-ui.badge></p>
                            @endif
                        </td>
                        <td class="text-ink-muted">{{ $row->parking_type === 'multiple' ? 'Multiple' : 'Fixed' }}</td>
                        <td class="text-sm">
                            {{ implode(', ', array_map(fn ($p) => $p->location_name, $row->places)) ?: '—' }}
                            @if ($row->missing > 0)
                                <span class="text-xs text-amber-700 dark:text-amber-300">({{ $row->missing }} deleted)</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->updated_at ?? $row->created_at)->format('d-m-Y') }}</td>
                        <td class="w-px whitespace-nowrap text-right">
                            <x-ui.dropdown>
                                <x-ui.dropdown-item icon="map" :href="route('parking.vehicle', $row->vehicle_id)">Parking page</x-ui.dropdown-item>
                                <x-ui.dropdown-item icon="wrench" :href="route('parking.assignments.edit', $row->id)">Edit</x-ui.dropdown-item>
                                <x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $row->id }})">Remove</x-ui.dropdown-item>
                            </x-ui.dropdown>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="parking" title="No assignments found">{{ $noAcademies ? 'No academies are assigned to you, so there are no vehicles to show. Ask an admin to add your academies.' : ($search !== '' ? 'No vehicle matches this RC number.' : 'Vehicles given parking places appear here.') }}</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
            <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
        </x-ui.table>

        <x-slot:aside>
            <x-ui.card title="Coverage" icon="bus">
                <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ $assigned }}</span> vehicles have a parking place</p>
                <p class="mt-1 text-sm text-ink-muted"><span class="font-semibold tabular-nums {{ $unassigned > 0 ? 'text-amber-700 dark:text-amber-300' : '' }}">{{ $unassigned }}</span> of {{ $active }} active vehicles have none, so the parking status can't check them.</p>
                @if ($duplicates > 0)
                    <x-ui.alert tone="warning" class="mt-3">{{ $duplicates }} {{ $duplicates === 1 ? 'vehicle has' : 'vehicles have' }} two assignments (the old system allowed it). The status uses all their places; remove the extra one to keep it clear.</x-ui.alert>
                @endif
            </x-ui.card>
            <x-ui.card title="Most used places" icon="map-pin">
                @if ($topPlaces === [])
                    <p class="text-sm text-ink-subtle">No assignments yet.</p>
                @else
                    <ul class="space-y-1.5 text-sm">
                        @foreach ($topPlaces as $id => $place)
                            <li class="flex justify-between gap-3"><a href="{{ route('parking.locations.edit', $id) }}" class="min-w-0 truncate text-ink hover:underline">{{ $place['name'] }}</a><span class="shrink-0 tabular-nums text-ink-muted">{{ $place['count'] }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.confirm name="assignment-delete" title="Remove parking assignment?" confirm="Remove" wire:click="delete">
        @if ($pending)
            @if ($pending->duplicates > 1)
                This removes one of the {{ $pending->duplicates }} assignments of <strong class="text-ink">{{ $pending->rc_number }}</strong> ({{ implode(', ', array_map(fn ($p) => $p->location_name, $pending->places)) ?: 'no places' }}), here and in the old system; its other assignment stays.
            @else
                <strong class="text-ink">{{ $pending->rc_number }}</strong> will have no parking place, here and in the old system; the parking status will show it as "No location assigned".
            @endif
        @endif
    </x-ui.confirm>
</div>
