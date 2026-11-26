<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Route Assign Management' => route('managements.show', '53'), 'Vehicle routes' => route('routeassign.index'), 'Without vehicle or route' => null]"
                      title="Without vehicle or route" description="Active routes of your academies with no vehicle, and active approved vehicles of the route vehicle types with no route." />

    <div class="grid gap-5 lg:grid-cols-2">
        <x-ui.card :title="'Routes without a vehicle ('.count($report['routes']).')'" icon="route" flush>
            <ul class="divide-y divide-line">
                @forelse ($report['routes'] as $r)
                    <li class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm" wire:key="r-{{ $r['id'] }}">
                        <span><a href="{{ route('routeassign.show', $r['id']) }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">{{ $r['route_name'] }}</a>
                            <span class="block text-xs text-ink-subtle">{{ $r['academy'] ?: '—' }} · {{ $r['type'] ?: '—' }}</span></span>
                        <x-ui.button size="sm" variant="secondary" :href="route('routeassign.show', $r['id'])">Assign</x-ui.button>
                    </li>
                @empty
                    <li class="px-4 py-6 text-sm text-ink-subtle">Every active route has a vehicle.</li>
                @endforelse
            </ul>
        </x-ui.card>
        <x-ui.card :title="'Vehicles without a route ('.count($report['vehicles']).')'" icon="bus" flush info="Active, approved vehicles whose type is a route vehicle type (a type any active route uses).">
            <ul class="divide-y divide-line">
                @forelse ($report['vehicles'] as $v)
                    <li class="px-4 py-2.5 text-sm" wire:key="v-{{ $v['vehicle_id'] }}">
                        <span class="font-medium tabular-nums">{{ $v['rc_number'] }}</span>
                        <span class="block text-xs text-ink-subtle">{{ $v['academy'] ?: '—' }} · {{ $v['type'] ?: '—' }}</span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-sm text-ink-subtle">Every such vehicle is on a route.</li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>
</div>
