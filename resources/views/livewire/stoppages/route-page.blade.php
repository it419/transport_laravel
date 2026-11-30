<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes' => null, 'Route Management' => route('managements.show', '24'), 'Routes' => route('stoppages.assigned'), $vehicle->rc_number => null]"
                      :title="'Route of '.$vehicle->rc_number"
                      :description="($vehicle->academy ?? 'NA').' · '.count($stops).' '.(count($stops) === 1 ? 'stop' : 'stops').' in the order the vehicle takes them'">
        <x-ui.button variant="secondary" icon="file-text" :href="route('stoppages.route.export', $vehicle->vehicle_id)">CSV</x-ui.button>
        <x-ui.button variant="secondary" icon="external-link" :href="route('stoppages.route.print', $vehicle->vehicle_id)" target="_blank">Print</x-ui.button>
        @if ($canAssign)
            <x-ui.button icon="map-pin" :href="route('stoppages.assign', ['academy' => $vehicle->academy_id, 'vehicle' => $vehicle->vehicle_id])">Add a stop</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ((int) $vehicle->status !== 1)
        <x-ui.alert tone="warning">This vehicle is no longer active; its stops are still listed as assigned.</x-ui.alert>
    @endif

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <x-ui.table>
            <x-slot:toolbar>
                <h2 class="text-sm font-semibold text-ink">Stops</h2>
                <span class="ml-auto text-xs text-ink-subtle">Road distance: <strong class="tabular-nums text-ink">{{ number_format($route['total_km'], 1) }} km</strong>{{ $route['measured'] < $route['legs'] ? ' ('.($route['legs'] - $route['measured']).' of '.$route['legs'].' legs not measured yet)' : '' }}</span>
                @if ($route['measured'] < $route['legs'])
                    <x-ui.button size="sm" variant="secondary" wire:click="measure" wire:loading.attr="disabled" wire:target="measure">Measure road</x-ui.button>
                @endif
            </x-slot:toolbar>
            <thead><tr><th scope="col">#</th><th scope="col">Stoppage</th><th scope="col" class="text-right">From academy</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody wire:loading.class="opacity-60">
                @forelse ($stops as $i => $s)
                    <tr wire:key="stop-{{ $s->assign_stoppage_id }}">
                        <td class="tabular-nums text-ink-subtle">{{ $i + 1 }}</td>
                        <td class="font-medium">{{ $s->stoppage_name }}<span class="block text-xs text-ink-subtle">{{ collect([$s->village_name, $s->block_name])->filter()->implode(' · ') ?: 'NA' }}</span></td>
                        <td class="text-right tabular-nums">{{ $s->distance_from_academy !== '' ? $s->distance_from_academy.' km' : '—' }}</td>
                        <td class="w-px whitespace-nowrap text-right">
                            @if (! in_array((int) $s->assign_stoppage_id, $mine, true))
                                <span class="text-xs text-ink-subtle">Assigned by {{ $s->academy ?? 'another academy' }}</span>
                            @endif
                            @if ($canOrder && in_array((int) $s->assign_stoppage_id, $mine, true))
                                <x-ui.button size="sm" variant="ghost" :disabled="$i === 0" wire:click="move({{ $s->assign_stoppage_id }}, 'up')" aria-label="Move {{ $s->stoppage_name }} up">↑</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" :disabled="$i === count($stops) - 1" wire:click="move({{ $s->assign_stoppage_id }}, 'down')" aria-label="Move {{ $s->stoppage_name }} down">↓</x-ui.button>
                            @endif
                            @if ($canUnassign && in_array((int) $s->assign_stoppage_id, $mine, true))
                                <x-ui.button size="sm" variant="danger-outline" wire:click="confirmUnassign({{ $s->assign_stoppage_id }})">Unassign</x-ui.button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-ui.empty-state icon="map-pin" title="No stops on this vehicle">Assign stoppages to build its route.</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>

        <x-ui.card title="Map" icon="map">
            <x-ui.google-map :data="$route['map']" :label="'Route of '.$vehicle->rc_number" height="h-[30rem]" />
            <p class="mt-2 text-xs text-ink-subtle">From the academy (A) through the stops in order, by road where it is measured (a dashed line where not yet).{{ $route['unplaced'] ? ' '.$route['unplaced'].' '.($route['unplaced'] === 1 ? 'stop has' : 'stops have').' no usable coordinates and '.($route['unplaced'] === 1 ? 'is' : 'are').' not shown.' : '' }}</p>
        </x-ui.card>
    </div>

    @if ($canUnassign)
        <x-ui.confirm name="stop-unassign" title="Take this stop off the route?" confirm="Unassign" wire:click="unassign">
            @if ($pending)<strong class="text-ink">{{ $pending->stoppage_name }}</strong> is taken off {{ $vehicle->rc_number }}'s route; it can be assigned again later. The change is recorded.@endif
        </x-ui.confirm>
    @endif
</div>
