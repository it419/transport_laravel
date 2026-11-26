<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'Student\'s heatmap' => null]" title="Student's heatmap"
                      description="Where students board: each stop of the vehicles' latest routes this year, sized by its students, with the academies' totals. Stops over 100 km from their academy are left out." />

    <x-ui.card>
        <div class="grid gap-3 lg:grid-cols-[1fr_1fr_2fr]">
            <x-ui.field label="Academies" for="academies" name="academies">
                <select id="academies" multiple wire:model.live="academies" class="ui-control h-28 py-1">
                    @foreach ($academyOptions as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </x-ui.field>
            <x-ui.field label="Zones" for="zones" name="zones">
                <select id="zones" multiple wire:model.live="zones" class="ui-control h-28 py-1">
                    @foreach ($zoneOptions as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </x-ui.field>
            <fieldset>
                <legend class="mb-1.5 text-sm font-medium text-ink">Show</legend>
                <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-3">
                    @foreach (\App\Livewire\Maps\Heatmap::LAYERS as $key => $label)
                        <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" value="{{ $key }}" wire:model.live="layers" class="h-4 w-4 rounded border-line-strong text-primary-600"> {{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
        </div>
    </x-ui.card>

    @if ($academies === [] && $zones === [])
        <x-ui.empty-state icon="map" title="Choose academies or zones">Their stops, students and routes appear on the map.</x-ui.empty-state>
    @else
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-ui.stat label="Students on routes" :value="number_format(array_sum(array_column($data['academies'], 'student_count')))" icon="users" />
            <x-ui.stat label="Stops" :value="number_format(count($data['stoppages']))" icon="map-pin" />
            <x-ui.stat label="Vehicle routes" :value="number_format(count($data['vehicle_routes']))" icon="route" />
            <x-ui.stat label="Coming on their own" :value="number_format(count($data['self_students']))" icon="user" />
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <x-ui.google-map :data="$map" label="Students by stop" height="h-[38rem]" />

            <x-ui.card title="Busiest stops" icon="chart" flush>
                <ul class="max-h-[38rem] divide-y divide-line overflow-y-auto">
                    @forelse (array_slice($data['stoppages'], 0, 30) as $s)
                        <li wire:key="hs-{{ md5($s['key']) }}" class="px-3 py-2 text-sm">
                            <button type="button" wire:click="showStop(@js($s['key']))" class="flex w-full items-baseline justify-between gap-2 text-left">
                                <span class="min-w-0"><span class="block truncate font-medium text-ink">{{ $s['stoppage_name'] }}</span><span class="block truncate text-xs text-ink-subtle">{{ $s['academy'] }} · {{ $s['rc_number'] }}</span></span>
                                <span class="tabular-nums text-ink">{{ $s['student_count'] }}</span>
                            </button>
                            @if ($stop !== null && mb_strtolower($stop) === mb_strtolower($s['key']))
                                <ul class="mt-2 space-y-0.5 text-xs text-ink-muted">
                                    @foreach ($stopStudents as $st)
                                        <li>{{ $st['name'] }} <span class="tabular-nums text-ink-subtle">({{ $st['admission_no'] }}) · {{ $st['rc_number'] }}</span></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @empty
                        <li class="p-4 text-sm text-ink-muted">No stops with students for this choice.</li>
                    @endforelse
                </ul>
            </x-ui.card>
        </div>
    @endif
</div>
