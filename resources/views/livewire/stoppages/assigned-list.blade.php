<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes' => null, 'Route Management' => route('managements.show', '24'), 'Routes' => null]"
                      title="Routes"
                      description="Each vehicle of your academies with the stops on its route, in order. Open one to reorder its stops, see it on the map or print it.">
        <x-ui.button variant="secondary" icon="map-pin" :href="route('stoppages.index')">Stoppages</x-ui.button>
        @if ($canAssign)
            <x-ui.button icon="bus" :href="route('stoppages.assign')">Assign a stop</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Vehicle number…" wire:model.live.debounce.300ms="search" aria-label="Search vehicle number" /></div>
            @if (count($academies) > 1)
                <x-ui.select class="w-full sm:w-48" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            @endif
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead><tr><th scope="col">Vehicle</th><th scope="col">Academy</th><th scope="col">Stops in order</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $r)
                <tr wire:key="route-{{ $r->vehicle_id }}">
                    <td class="font-medium">
                        <a href="{{ route('stoppages.route', $r->vehicle_id) }}" class="hover:underline">{{ $r->rc_number }}</a>
                        @if ((int) $r->vehicle_status !== 1)<x-ui.badge tone="neutral">Not active</x-ui.badge>@endif
                        <span class="block text-xs text-ink-subtle">{{ $r->stops }} {{ (int) $r->stops === 1 ? 'stop' : 'stops' }}</span>
                    </td>
                    <td class="text-ink-muted">{{ $r->academy ?? 'NA' }}</td>
                    <td class="max-w-xl text-sm text-ink-muted">{{ $r->stop_names }}</td>
                    <td class="w-px whitespace-nowrap text-right"><x-ui.button size="sm" variant="secondary" :href="route('stoppages.route', $r->vehicle_id)">Open route</x-ui.button></td>
                </tr>
            @empty
                <tr><td colspan="4"><x-ui.empty-state icon="route" title="No routes found">{{ $academy || trim($search) !== '' ? 'Try another search or filter.' : 'Vehicles with stops appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
