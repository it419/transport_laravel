<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'All vehicle GPS' => route('gps.track'), $d['rc'] => route('gps.live', $d['id']), 'History' => null]"
                      :title="'History: '.$d['rc']" description="The route the vehicle took, with ignition, moving, stopped and alarm events. Up to 31 days at a time.">
        @if ($kmlUrl)
            <x-ui.button variant="secondary" icon="external-link" :href="$kmlUrl">Download KML</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.card>
        <div class="flex flex-wrap items-end gap-3">
            <x-ui.field label="From" for="from" name="from" class="w-40"><x-ui.input id="from" type="date" wire:model="from" /></x-ui.field>
            <x-ui.field label="Time" for="fromTime" name="fromTime" class="w-28"><x-ui.input id="fromTime" type="time" wire:model="fromTime" /></x-ui.field>
            <x-ui.field label="To" for="to" name="to" class="w-40"><x-ui.input id="to" type="date" wire:model="to" /></x-ui.field>
            <x-ui.field label="Time" for="toTime" name="toTime" class="w-28"><x-ui.input id="toTime" type="time" wire:model="toTime" /></x-ui.field>
            <x-ui.button wire:click="show" wire:loading.attr="disabled" wire:target="show">Show</x-ui.button>
            <span wire:loading wire:target="show" class="pb-2 text-xs text-ink-subtle">Loading…</span>
        </div>
        @if ($error)
            <x-ui.alert tone="danger" class="mt-4">{{ $error }}</x-ui.alert>
        @endif
    </x-ui.card>

    @if ($history)
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-ui.stat label="Distance" :value="number_format($history['distance_km'], 1).' km'" icon="route" />
            <x-ui.stat label="Top speed" :value="number_format($history['max_speed_kmh'], 1).' km/h'" icon="zap" />
            <x-ui.stat label="Average speed" :value="number_format($history['avg_speed_kmh'], 1).' km/h'" icon="chart" />
            <x-ui.stat label="GPS fixes" :value="number_format($history['total'])" icon="map-pin">{{ $history['thinned'] ? 'Line drawn through '.count($history['path']).' of them' : '' }}</x-ui.stat>
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <x-ui.google-map :data="$map" :label="'Route of '.$d['rc']" height="h-[34rem]" />

            <x-ui.card :title="count($history['events']).' events'" icon="bell" flush>
                <ul class="max-h-[31rem] divide-y divide-line overflow-y-auto">
                    @if ($history['first'])
                        <li class="px-3 py-2 text-sm"><span class="font-medium text-ink">Start</span> <span class="tabular-nums text-ink-muted">{{ $history['first']['time'] }}</span><p class="text-xs text-ink-subtle">{{ $history['first']['address'] }}</p></li>
                    @endif
                    @foreach ($history['events'] as $i => $e)
                        <li wire:key="ev-{{ $i }}" class="px-3 py-2 text-sm">
                            @if ($e['lat'] !== null)
                                <button type="button" class="text-left" @click="$dispatch('gmap-focus', { id: 'e{{ $i }}' })"><span class="font-medium text-ink">{{ \App\Livewire\Gps\History::eventName($e['label']) }}</span></button>
                            @else
                                <span class="font-medium text-ink">{{ \App\Livewire\Gps\History::eventName($e['label']) }}</span>
                            @endif
                            <span class="tabular-nums text-ink-muted">{{ $e['time'] }}</span>
                            @if ($e['address'] !== '')<p class="text-xs text-ink-subtle">{{ $e['address'] }}</p>@endif
                        </li>
                    @endforeach
                    @if ($history['last'])
                        <li class="px-3 py-2 text-sm"><span class="font-medium text-ink">End</span> <span class="tabular-nums text-ink-muted">{{ $history['last']['time'] }}</span><p class="text-xs text-ink-subtle">{{ $history['last']['address'] }}</p></li>
                    @endif
                    @if ($history['total'] === 0)
                        <li class="p-4 text-sm text-ink-muted">No GPS fixes in this range.</li>
                    @endif
                </ul>
            </x-ui.card>
        </div>
    @endif
</div>
