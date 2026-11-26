@php($maps = fn ($r) => 'https://www.google.com/maps?q='.urlencode($r->point[0].','.$r->point[1]))
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Vehicle Parking' => null, 'Parking locations' => null]" title="Parking locations"
                      description="Places where vehicles are parked. A vehicle counts as parked there when its GPS position is within 100 m.">
        <x-ui.button icon="map-pin" :href="route('parking.locations.create')">Add location</x-ui.button>
    </x-ui.page-header>

    <x-ui.with-aside>
        <x-ui.table>
            <x-slot:toolbar>
                <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search locations…" wire:model.live.debounce.300ms="search" aria-label="Search locations" /></div>
                <x-ui.select class="w-full sm:w-48" wire:model.live="type" placeholder="All types" :options="$types" aria-label="Type" />
                <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
            </x-slot:toolbar>
            <thead>
                <tr>
                    <th scope="col" class="w-12">#</th>
                    <th scope="col">Location</th>
                    <th scope="col">Type</th>
                    <th scope="col">Coordinates</th>
                    <th scope="col">Vehicles assigned</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody wire:loading.class="opacity-60">
                @forelse ($rows as $row)
                    <tr wire:key="loc-{{ $row->id }}">
                        <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                        <td class="font-medium">{{ $row->location_name }}</td>
                        <td><x-ui.badge tone="neutral">{{ $row->type_label }}</x-ui.badge></td>
                        <td class="whitespace-nowrap text-xs tabular-nums text-ink-muted">
                            @if ($row->point)
                                <a href="{{ $maps($row) }}" target="_blank" rel="noopener" class="hover:underline">{{ number_format($row->point[0], 5) }}, {{ number_format($row->point[1], 5) }}</a>
                            @else
                                <span class="text-amber-700 dark:text-amber-300">Not set</span>
                            @endif
                        </td>
                        <td class="text-sm">
                            @if ($row->vehicles === [] && $row->others === 0)
                                <span class="text-ink-subtle">None</span>
                            @else
                                <span class="tabular-nums">{{ count($row->vehicles) + $row->others }}</span>
                                <span class="text-xs text-ink-subtle">{{ implode(', ', array_slice($row->vehicles, 0, 3)) }}{{ count($row->vehicles) > 3 ? ' …' : '' }}</span>
                                @if ($row->others > 0)
                                    <span class="text-xs text-ink-subtle">{{ $row->vehicles !== [] ? '+ ' : '' }}{{ $row->others }} of {{ $row->others === 1 ? 'another academy' : 'other academies' }}</span>
                                @endif
                            @endif
                        </td>
                        <td class="w-px whitespace-nowrap text-right">
                            <x-ui.dropdown>
                                @if ($row->others === 0)
                                    <x-ui.dropdown-item icon="wrench" :href="route('parking.locations.edit', $row->id)">Edit</x-ui.dropdown-item>
                                @endif
                                <x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $row->id }})">Delete</x-ui.dropdown-item>
                            </x-ui.dropdown>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="map-pin" title="No locations found">{{ $search !== '' || $type !== '' ? 'Try another search or type.' : 'Added parking locations appear here.' }}</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
            <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
        </x-ui.table>

        <x-slot:aside>
            <x-ui.card>
                <h2 class="text-sm font-semibold text-ink">On the map</h2>
                <p class="mb-3 mt-0.5 text-xs text-ink-subtle">The {{ count($points) }} locations on this page.</p>
                <x-ui.map :points="$points" label="Parking locations on this page" :fit="true" />
            </x-ui.card>
            <x-ui.card>
                <h2 class="text-sm font-semibold text-ink">{{ $total }} locations</h2>
                <dl class="mt-3 space-y-1.5 text-sm">
                    @foreach ($byType as $label => $count)
                        <div class="flex justify-between"><dt class="text-ink-muted">{{ $label }}</dt><dd class="tabular-nums">{{ $count }}</dd></div>
                    @endforeach
                </dl>
                <p class="mt-3 border-t border-line pt-3 text-xs text-ink-subtle">{{ $unused }} have no vehicle assigned.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.modal name="location-delete" title="Delete parking location?" width="max-w-md">
        @php($blocked = count($blockedBy) + $blockedByOthers)
        @if ($pending && $blocked > 0)
            <x-ui.alert tone="warning"><strong>{{ $pending->location_name }}</strong> is assigned to {{ $blocked }} {{ $blocked === 1 ? 'vehicle' : 'vehicles' }}: {{ implode(', ', [...$blockedBy, ...($blockedByOthers > 0 ? [$blockedByOthers.' of '.($blockedByOthers === 1 ? 'another academy' : 'other academies')] : [])]) }}. Change their parking assignment first.</x-ui.alert>
        @elseif ($pending)
            <p class="text-sm text-ink-muted"><strong class="text-ink">{{ $pending->location_name }}</strong> is not assigned to any vehicle and will be deleted for good, here and in the old system.</p>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'location-delete')">{{ $blocked > 0 ? 'Close' : 'Cancel' }}</x-ui.button>
            @if ($pending && $blocked === 0)
                <x-ui.button variant="danger" wire:click="delete" x-on:click="$dispatch('close-modal', 'location-delete')">Delete</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
