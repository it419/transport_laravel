@php($distance = fn (float $m) => $m < 1000 ? number_format($m).' m' : number_format($m / 1000, 1).' km')
<div class="space-y-5">
    <x-ui.page-header banner icon="map-pin" :breadcrumbs="['Fleet' => null, 'Vehicle Parking' => null, 'Parking locations' => route('parking.locations.index'), ($locationId ? 'Edit' : 'Add') => null]"
                      :title="$locationId ? 'Edit parking location' : 'Add a parking location'"
                      description="Click the map where vehicles park (or drag the pin), or type or paste the coordinates. Vehicles within 100 m of it count as parked there." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                <div class="grid gap-4 lg:grid-cols-[1fr_14rem]">
                    <x-ui.field label="Location name" for="name" name="name" required>
                        <x-ui.input id="name" name="name" wire:model.live.debounce.500ms="name" maxlength="255" placeholder="e.g. Baru Sahib bus depot" />
                    </x-ui.field>
                    <x-ui.field label="Type" for="type" name="type" required>
                        <x-ui.select id="type" name="type" wire:model="type" placeholder="Select type" :options="$types" />
                    </x-ui.field>
                </div>

                <x-ui.map :points="$points" :circle="$point ? ['lat' => $point[0], 'lng' => $point[1], 'metres' => \App\Queries\Parking\ParkingLocationQuery::NEAR_METRES] : null"
                          :pick="['lat' => 'latitude', 'lng' => 'longitude']" height="h-[26rem]" label="Pick the parking location on the map" />
                <p class="-mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-subtle" aria-hidden="true">
                    <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-pick align-middle"></span>This location (100 m circle)</span>
                    <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-near align-middle"></span>Saved within 100 m</span>
                    <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-place align-middle"></span>Other saved locations within 1 km</span>
                </p>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Latitude" for="latitude" name="latitude" required hint="Paste “30.70, 76.70” here to fill both.">
                        <x-ui.input id="latitude" name="latitude" wire:model.live.debounce.500ms="latitude" inputmode="decimal" placeholder="e.g. 30.698464" />
                    </x-ui.field>
                    <x-ui.field label="Longitude" for="longitude" name="longitude" required>
                        <x-ui.input id="longitude" name="longitude" wire:model.live.debounce.500ms="longitude" inputmode="decimal" placeholder="e.g. 76.685812" />
                    </x-ui.field>
                </div>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('parking.locations.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $locationId ? 'Save changes' : 'Save location' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Already on record nearby?" icon="map-pin">
                @if (! $point)
                    <p class="text-sm text-ink-subtle">Set the point to see the locations already saved around it.</p>
                @elseif ($near !== [])
                    <x-ui.alert tone="warning">{{ count($near) === 1 ? 'A location is' : count($near).' locations are' }} already saved within 100 m. Vehicles parked here would count for {{ count($near) === 1 ? 'it' : 'them' }} too, so check this isn't the same place.</x-ui.alert>
                    <ul class="mt-3 space-y-2" data-testid="near-list">
                        @foreach ($near as $place)
                            <li wire:key="near-{{ $place->id }}" class="flex items-center justify-between gap-3 rounded-lg border border-line p-2.5 text-sm">
                                <span class="min-w-0"><a href="{{ route('parking.locations.edit', $place->id) }}" class="font-medium text-ink hover:underline">{{ $place->location_name }}</a><span class="block text-xs text-ink-subtle">{{ $place->type_label }}</span></span>
                                <span class="shrink-0 tabular-nums text-amber-700 dark:text-amber-300">{{ $distance($place->metres) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-sm text-ink"><x-ui.icon name="check-circle" class="mr-1 inline h-4 w-4 text-emerald-600" />No other location within 100 m.</p>
                    <p class="mt-1 text-xs text-ink-subtle">{{ $nearbyCount }} {{ $nearbyCount === 1 ? 'location is' : 'locations are' }} within 1 km, shown on the map.</p>
                @endif
            </x-ui.card>
            <x-ui.card title="A good location" icon="info">
                <ul class="list-disc space-y-1.5 pl-4 text-sm text-ink-muted">
                    <li>Put the pin where the vehicle actually stands overnight, not at the building's gate or the road.</li>
                    <li>Name it so drivers and staff recognise it: the place, then what it is (“Cheema – academy ground”).</li>
                    <li>One location per place. Vehicles are matched to the nearest of their assigned locations.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
