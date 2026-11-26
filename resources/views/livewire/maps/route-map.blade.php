@php
    $colours = \App\Livewire\Maps\RouteMap::COLOURS;
    $straight = collect($map['lines'])->where('straight', true)->count();
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'Map' => null]" title="Map"
                      description="Each vehicle's assigned stoppages in order, starting at its academy, along the roads. Choose academies, or one vehicle." />

    <x-ui.card>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.field label="Academies" for="academies" name="academies">
                <select id="academies" multiple wire:model.live="academies" class="ui-control h-28 py-1" aria-describedby="academies-hint">
                    @foreach ($academyOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
                <p id="academies-hint" class="mt-1 text-xs text-ink-subtle">Ctrl-click to choose several.</p>
            </x-ui.field>
            <x-ui.field label="Vehicle" for="vehicle" name="vehicle">
                <x-ui.select id="vehicle" wire:model.live="vehicle" placeholder="All vehicles of the academies" :options="$vehicleOptions" />
            </x-ui.field>
            <x-ui.field label="Show" for="show" name="show">
                <x-ui.select id="show" wire:model.live="show" :options="['' => 'Stops and routes', 'route' => 'Routes only', 'stoppage' => 'Stoppages only', 'academy' => 'Academies only']" />
            </x-ui.field>
            <x-ui.field label="Road" for="mode" name="mode">
                <x-ui.select id="mode" wire:model.live="mode" :options="['km' => 'Shortest distance', 'time' => 'Least time']" />
            </x-ui.field>
        </div>
    </x-ui.card>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <x-ui.google-map :data="$map" label="Vehicle routes" height="h-[36rem]" />
        <x-ui.card :title="count($routes).' '.(count($routes) === 1 ? 'vehicle' : 'vehicles')" icon="route" flush>
            <ul class="max-h-[33rem] divide-y divide-line overflow-y-auto">
                @forelse ($routes as $i => $route)
                    <li wire:key="rt-{{ $route['vehicle_id'] }}" class="flex items-center gap-3 px-3 py-2 text-sm">
                        <span class="h-3 w-3 shrink-0 rounded-full" style="background: {{ $colours[$i % count($colours)] }}" aria-hidden="true"></span>
                        <span class="min-w-0 flex-1"><span class="block font-medium text-ink">{{ $route['rc_number'] }}</span><span class="block truncate text-xs text-ink-subtle">{{ $route['academy'] }}</span></span>
                        <span class="text-xs tabular-nums text-ink-muted">{{ collect($route['stops'])->where('academy', false)->count() }} stops</span>
                    </li>
                @empty
                    <li class="p-4 text-sm text-ink-muted">Choose academies or a vehicle.</li>
                @endforelse
            </ul>
            @if ($straight > 0)
                <p class="border-t border-line p-3 text-xs text-ink-subtle">{{ $straight }} {{ $straight === 1 ? 'leg is' : 'legs are' }} drawn straight (dashed): the road shape is fetched on the next load.</p>
            @endif
        </x-ui.card>
    </div>
</div>
