@php
    $csv = route('maps.vehicles.csv', array_filter(['academy' => $academy, 'vehicle' => $vehicle, 'distance' => $distance ?: null]));
    $straight = collect($map['lines'])->where('straight', true)->count();
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'All vehicle map' => null]" title="All vehicle map"
                      description="Each vehicle's latest route this year (since 1 April): its start, stops in order with their students, and where it parks. Distances are by road from the academy.">
        @if ($routes !== [])
            <x-ui.button variant="secondary" icon="external-link" :href="$csv">Download CSV</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.card>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <x-ui.field label="Academy" for="academy" name="academy"><x-ui.select id="academy" wire:model.live="academy" placeholder="Choose an academy" :options="$academyOptions" /></x-ui.field>
            <x-ui.field label="Vehicle" for="vehicle" name="vehicle"><x-ui.select id="vehicle" wire:model.live="vehicle" placeholder="All vehicles" :options="$vehicleOptions" /></x-ui.field>
            <x-ui.field label="Distance from academy" for="distance" name="distance"><x-ui.select id="distance" wire:model.live="distance" placeholder="Any distance" :options="\App\Livewire\Maps\VehicleMap::DISTANCES" /></x-ui.field>
            <x-ui.field label="View" for="view" name="view"><x-ui.select id="view" wire:model.live="view" :options="['route' => 'Route', 'students' => 'Stops with students only']" /></x-ui.field>
            <x-ui.field label="Road" for="mode" name="mode"><x-ui.select id="mode" wire:model.live="mode" :options="['km' => 'Shortest distance', 'time' => 'Least time']" /></x-ui.field>
        </div>
    </x-ui.card>

    @if ($routes === [])
        <x-ui.empty-state icon="route" title="Choose an academy or a vehicle">Its vehicles' routes, stops and students appear here.</x-ui.empty-state>
    @else
        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_26rem]">
            <div class="space-y-2">
                <x-ui.google-map :data="$map" label="Vehicle routes, stops and students" height="h-[38rem]" />
                @if ($unmeasured > 0 || $straight > 0)
                    <p class="text-xs text-ink-subtle">
                        @if ($unmeasured > 0){{ $unmeasured }} {{ $unmeasured === 1 ? 'stop is' : 'stops are' }} not measured yet from the academy (measured on the next loads; left out while a distance is chosen). @endif
                        @if ($straight > 0){{ $straight }} dashed {{ $straight === 1 ? 'line' : 'lines' }}: road shape not fetched yet, or the way to the parking spot. @endif
                    </p>
                @endif
            </div>

            {{-- Route panel (user extra): each vehicle's stops in order, students per stop, road km from the saved legs --}}
            <x-ui.card :title="count($panel).' '.(count($panel) === 1 ? 'route' : 'routes')" icon="route" flush>
                <ul class="max-h-[38rem] divide-y divide-line overflow-y-auto">
                    @foreach ($panel as $p)
                        <li wire:key="panel-{{ $p['vehicle_id'] }}">
                            <button type="button" wire:click="$set('open', {{ $open === $p['vehicle_id'] ? 'null' : $p['vehicle_id'] }})" class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-surface-muted" aria-expanded="{{ $open === $p['vehicle_id'] ? 'true' : 'false' }}">
                                <span class="h-3 w-3 shrink-0 rounded-full" style="background: {{ $p['color'] }}" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-medium text-ink">{{ $p['rc_number'] }}</span>
                                    <span class="block text-xs text-ink-subtle">{{ $p['stops'] }} stops · {{ $p['students'] }} students · {{ number_format($p['km'], 1) }} km{{ $p['legs_missing'] > 0 ? ' + '.$p['legs_missing'].' legs not fetched yet' : '' }}</span>
                                </span>
                                <x-ui.icon :name="$open === $p['vehicle_id'] ? 'chevron-down' : 'chevron-right'" class="h-4 w-4 text-ink-subtle" />
                            </button>
                            @if ($open === $p['vehicle_id'])
                                <ol class="space-y-2 px-3 pb-3">
                                    @foreach ($p['stop_list'] as $i => $stop)
                                        <li class="rounded-lg border border-line p-2 text-sm">
                                            <div class="flex items-baseline justify-between gap-2">
                                                <span class="font-medium text-ink">{{ $i + 1 }}. {{ $stop['name'] }}</span>
                                                <span class="text-xs tabular-nums text-ink-subtle">{{ $stop['km'] !== null ? number_format($stop['km'], 1).' km' : 'not measured yet' }}</span>
                                            </div>
                                            @if ($stop['students'] !== [])
                                                <ul class="mt-1 text-xs text-ink-muted">
                                                    @foreach ($stop['students'] as $st)
                                                        <li>{{ $st['name'] }} <span class="tabular-nums text-ink-subtle">({{ $st['admission_no'] }})</span></li>
                                                    @endforeach
                                                </ul>
                                            @else
                                                <p class="mt-1 text-xs text-ink-subtle">No students.</p>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        </div>

        {{-- Add or remove a student on a stop (CI3's two boxes) --}}
        <div class="grid gap-4 lg:grid-cols-2" x-data="{ addVehicle: '', addStop: '', addStudent: '', removeVehicle: '', removeAdm: '' }">
            <x-ui.card title="Add a student to a stop" icon="users">
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.field label="Vehicle" for="addVehicle" name="stop">
                        <select id="addVehicle" x-model="addVehicle" class="ui-control h-9"><option value="">Choose</option>
                            @foreach ($routes as $route)<option value="{{ $route['vehicle_id'] }}">{{ $route['rc_number'] }}</option>@endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field label="Stop" for="addStop" name="stop">
                        <select id="addStop" x-model="addStop" class="ui-control h-9"><option value="">Choose</option>
                            @foreach ($routes as $route)
                                @foreach ($route['stops'] as $i => $stop)
                                    <option value="{{ $stop['st_rt_id'] }}" x-show="addVehicle === '{{ $route['vehicle_id'] }}'">{{ $i + 1 }}. {{ $stop['name'] }}</option>
                                @endforeach
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field label="Student" for="studentSearch" name="student" class="sm:col-span-2">
                        <x-ui.input id="studentSearch" type="search" wire:model.live.debounce.300ms="studentSearch" placeholder="Name or admission number…" autocomplete="off" />
                        @if ($studentMatches !== [])
                            <ul class="mt-1 max-h-40 divide-y divide-line overflow-y-auto rounded-lg border border-line">
                                @foreach ($studentMatches as $m)
                                    <li><label class="flex cursor-pointer items-center gap-2 px-2 py-1 text-sm hover:bg-surface-muted"><input type="radio" name="student" value="{{ $m['id'] }}" x-model="addStudent"> {{ $m['student_name'] }} <span class="tabular-nums text-ink-subtle">({{ $m['adm_no'] }})</span></label></li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.field>
                </div>
                <div class="mt-3 flex justify-end">
                    <x-ui.button x-bind:disabled="!addVehicle || !addStop || !addStudent" x-on:click="$wire.addStudent(Number(addVehicle), Number(addStop), Number(addStudent))">Add student</x-ui.button>
                </div>
            </x-ui.card>

            <x-ui.card title="Remove a student from a stop" icon="x-circle">
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.field label="Vehicle" for="removeVehicle" name="remove">
                        <select id="removeVehicle" x-model="removeVehicle" class="ui-control h-9"><option value="">Choose</option>
                            @foreach ($routes as $route)<option value="{{ $route['vehicle_id'] }}">{{ $route['rc_number'] }}</option>@endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field label="Admission number" for="removeAdm" name="remove"><x-ui.input id="removeAdm" x-model="removeAdm" autocomplete="off" /></x-ui.field>
                </div>
                <p class="mt-2 text-xs text-ink-subtle">If the student is the only one on their stop, the stop is removed from the route too (as in the old system).</p>
                <div class="mt-3 flex justify-end">
                    <x-ui.button variant="danger" x-bind:disabled="!removeVehicle || !removeAdm" x-on:click="if (confirm('Remove this student from the stop? If they are its only student, the stop is removed too.')) $wire.removeStudent(Number(removeVehicle), removeAdm)">Remove student</x-ui.button>
                </div>
            </x-ui.card>
        </div>
    @endif
</div>
