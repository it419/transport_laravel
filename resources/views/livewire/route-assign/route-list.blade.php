<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Route Assign Management' => route('managements.show', '53'), 'Vehicle routes' => null]" title="Vehicle routes"
                      description="Named routes of your academies and the vehicle on each. Open a route to assign, replace or take off its vehicle.">
        <x-ui.button variant="secondary" icon="bus" :href="route('routeassign.unassigned')">Without vehicle or route</x-ui.button>
        <x-ui.button icon="route" :href="route('routeassign.create')">Add route</x-ui.button>
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.input class="w-full sm:w-56" wire:model.live.debounce.400ms="search" placeholder="Search route name" aria-label="Search route name" />
            <x-ui.select class="w-full sm:w-56" wire:model.live="academy" placeholder="All academies" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-52" wire:model.live="type" placeholder="All vehicle types" :options="$types" aria-label="Vehicle type" />
            <x-ui.select class="w-full sm:w-44" wire:model.live="vehicle" placeholder="With or without vehicle" :options="['with' => 'With a vehicle', 'without' => 'Without a vehicle']" aria-label="Vehicle" />
            <label class="inline-flex items-center gap-2 text-sm text-ink-muted"><input type="checkbox" wire:model.live="removed" class="rounded border-line-strong"> Show removed</label>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Route</th>
                <th scope="col">Academy · Zone</th>
                <th scope="col">Vehicle type</th>
                <th scope="col">Vehicle</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Open</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="route-{{ $row->id }}">
                    <td>
                        <a href="{{ route('routeassign.show', $row->id) }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">{{ $row->route_name }}</a>
                        @if ((int) $row->status !== 1)<x-ui.badge tone="neutral">Removed</x-ui.badge>@endif
                    </td>
                    <td class="text-ink-muted">{{ $row->academy_name ?: '—' }} · {{ $row->zone_name ?: '—' }}</td>
                    <td class="text-ink-muted">{{ $row->type_name ?: '—' }}</td>
                    <td class="whitespace-nowrap">
                        @forelse ($vehicles[$row->id] ?? [] as $v)
                            <div class="tabular-nums">{{ $v['rc_number'] }}</div>
                        @empty
                            <x-ui.badge tone="warning" dot>No vehicle</x-ui.badge>
                        @endforelse
                    </td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $row->created_at ? \Illuminate\Support\Carbon::parse($row->created_at)->format('d M Y') : '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right"><x-ui.button size="sm" variant="secondary" :href="route('routeassign.show', $row->id)">Open</x-ui.button></td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="route" title="No routes found">Try another filter.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
