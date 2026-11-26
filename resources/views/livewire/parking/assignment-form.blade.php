@php
    $statusTone = ['present' => 'success', 'away' => 'danger', 'stale' => 'warning', 'no_data' => 'neutral', 'no_gps' => 'neutral', 'no_location' => 'warning'];
    $distance = fn (?float $m) => $m === null ? '—' : ($m < 1000 ? number_format($m).' m' : number_format($m / 1000, 1).' km');
@endphp
<div class="space-y-5">
    <x-ui.page-header banner icon="parking" :breadcrumbs="['Fleet' => null, 'Vehicle Parking' => null, 'Parking assignments' => route('parking.assignments.index'), ($assignmentId ? 'Edit' : 'Assign') => null]"
                      :title="$assignmentId ? 'Edit parking assignment' : 'Assign parking to a vehicle'"
                      description="Choose the vehicle and the places it may park overnight. Fixed: one place. Multiple: any of several (e.g. depot or driver's home)." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                @if ($droppedPlaces > 0)
                    <x-ui.alert tone="warning">{{ $droppedPlaces }} {{ $droppedPlaces === 1 ? 'place this assignment listed was' : 'places this assignment listed were' }} deleted and {{ $droppedPlaces === 1 ? 'has' : 'have' }} been taken off the list. Save to keep the assignment without {{ $droppedPlaces === 1 ? 'it' : 'them' }}.</x-ui.alert>
                @endif
                <div class="grid gap-4 lg:grid-cols-[1fr_16rem]">
                    <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required :hint="$assignmentId ? null : 'Only vehicles without a parking assignment are listed.'">
                        <x-ui.select id="vehicleId" name="vehicleId" wire:model.live="vehicleId" placeholder="Select vehicle" :options="$vehicles" />
                    </x-ui.field>
                    <x-ui.field label="Parking type" for="parkingType" name="parkingType" required>
                        <x-ui.select id="parkingType" name="parkingType" wire:model.live="parkingType" :options="$types" />
                    </x-ui.field>
                </div>

                <x-ui.field :label="$parkingType === 'fixed' ? 'Parking location' : 'Parking locations'" for="locationSearch" name="locationIds" required>
                    <div class="space-y-3">
                        <div class="flex flex-wrap gap-2" data-testid="chosen-locations">
                            @forelse ($chosen as $place)
                                <span wire:key="chosen-{{ $place->id }}" class="inline-flex items-center gap-1.5 rounded-full border border-primary-200 bg-primary-50 py-1 pl-3 pr-1 text-sm text-primary-800 dark:border-primary-500/30 dark:bg-primary-500/10 dark:text-primary-200">
                                    {{ $place->location_name }}
                                    <button type="button" wire:click="toggleLocation({{ $place->id }})" class="rounded-full p-0.5 hover:bg-primary-100 dark:hover:bg-primary-500/20" aria-label="Remove {{ $place->location_name }}"><x-ui.icon name="x" class="h-3.5 w-3.5" /></button>
                                </span>
                            @empty
                                <span class="text-sm text-ink-subtle">None chosen yet. Search below.</span>
                            @endforelse
                        </div>
                        <x-ui.input id="locationSearch" icon="search" type="search" wire:model.live.debounce.250ms="locationSearch" placeholder="Search parking locations by name…" />
                        @if ($locationSearch !== '')
                            <ul class="max-h-72 divide-y divide-line overflow-y-auto rounded-lg border border-line" data-testid="location-matches">
                                @forelse ($matches as $place)
                                    @php($on = in_array($place->id, $locationIds, true))
                                    <li wire:key="match-{{ $place->id }}">
                                        <button type="button" wire:click="toggleLocation({{ $place->id }})" @class(['flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-surface-muted', 'bg-primary-50 dark:bg-primary-500/10' => $on])>
                                            <span class="min-w-0"><span class="font-medium text-ink">{{ $place->location_name }}</span> <span class="text-xs text-ink-subtle">{{ $place->type_label }}</span></span>
                                            <span class="shrink-0 text-xs {{ $on ? 'font-medium text-primary-700 dark:text-primary-300' : 'text-ink-subtle' }}">{{ $on ? 'Chosen' : ($parkingType === 'fixed' && $chosen !== [] ? 'Use instead' : 'Add') }}</span>
                                        </button>
                                    </li>
                                @empty
                                    <li class="px-3 py-2 text-sm text-ink-subtle">No location matches. <a href="{{ route('parking.locations.create') }}" class="text-primary-700 hover:underline dark:text-primary-300">Add a parking location</a></li>
                                @endforelse
                            </ul>
                        @endif
                    </div>
                </x-ui.field>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('parking.assignments.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $assignmentId ? 'Save changes' : 'Assign parking' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Where it is now" icon="map">
                @if (! $vehicleId)
                    <p class="text-sm text-ink-subtle">Choose a vehicle to see its GPS position next to the chosen places.</p>
                @elseif ($now)
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <x-ui.badge :tone="$statusTone[$now->status]" dot>{{ \App\Queries\Parking\ParkingStatusQuery::STATUSES[$now->status][0] }}</x-ui.badge>
                        @if ($now->gps_at)<span class="text-xs tabular-nums text-ink-subtle">GPS {{ \Illuminate\Support\Carbon::parse($now->gps_at)->format('d-m-Y H:i') }}</span>@endif
                    </div>
                    @if ($now->address)<p class="mb-3 text-xs text-ink-muted">{{ $now->address }}</p>@endif
                    @if ($now->nearest)
                        <p class="mb-3 text-xs text-ink-muted">Nearest saved place: {{ $now->nearest->location_name }}, {{ $distance($now->metres) }}</p>
                    @endif
                    @if ($points !== [])
                        <x-ui.map :points="$points" label="Chosen places and the vehicle's position" :fit="true" height="h-64" />
                    @else
                        <p class="text-sm text-ink-subtle">No GPS position and no place chosen yet, so nothing to show on a map.</p>
                    @endif
                    <p class="mt-2 text-xs text-ink-subtle">The status here is for the saved assignment; it changes once you save.</p>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
