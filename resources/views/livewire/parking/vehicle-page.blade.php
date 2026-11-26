@php
    $tones = ['present' => 'success', 'away' => 'danger', 'stale' => 'warning', 'no_data' => 'neutral', 'no_gps' => 'neutral', 'no_location' => 'warning'];
    $stateTones = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
    $distance = fn (?float $m) => $m === null ? '—' : ($m < 1000 ? number_format($m).' m' : number_format($m / 1000, 2).' km');
    $statusLabel = $now ? \App\Queries\Parking\ParkingStatusQuery::STATUSES[$now->status][0] : null;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Vehicle Parking' => null, 'Parking status' => route('parking.status'), $vehicle->rc_number => null]"
                      :title="$vehicle->rc_number"
                      :description="implode(' · ', array_filter([$vehicle->maker_model, $vehicle->category_name, $vehicle->academy ?? 'No academy']))">
        @if ($canAssign)
            @if ($assignments === [])
                <x-ui.button icon="parking" :href="route('parking.assignments.create', ['vehicle' => $vehicle->vehicle_id])">Assign parking</x-ui.button>
            @else
                <x-ui.button variant="secondary" icon="wrench" :href="route('parking.assignments.edit', $assignments[0]->id)">Edit parking places</x-ui.button>
            @endif
        @endif
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.card>
            <p class="text-xs text-ink-subtle">Parking status</p>
            <div class="mt-1.5">
                @if ($now)
                    <x-ui.badge :tone="$tones[$now->status]" dot>{{ $statusLabel }}</x-ui.badge>
                @else
                    <span class="text-sm text-ink-muted">Not checked: the vehicle is on hold or not a trust vehicle.</span>
                @endif
            </div>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs text-ink-subtle">Distance to nearest place</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-ink">{{ $distance($now?->metres) }}</p>
            <p class="text-xs text-ink-subtle">{{ $now?->nearest?->location_name ?? 'No place to compare with' }}</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs text-ink-subtle">Last GPS position</p>
            <p class="mt-1 text-sm tabular-nums text-ink">{{ $now?->gps_at ? \Illuminate\Support\Carbon::parse($now->gps_at)->format('d-m-Y H:i') : '—' }}{{ $now?->gps_state ? ' · '.$now->gps_state : '' }}</p>
            <p class="line-clamp-2 text-xs text-ink-subtle">{{ $now?->address ?? ($vehicle->gps_installed === 'Yes' ? 'No position received yet.' : 'No GPS device recorded.') }}</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs text-ink-subtle">Last-parking reports</p>
            @if ($canReports)
                <p class="mt-1 text-2xl font-semibold tabular-nums text-ink">{{ count($recent) }}</p>
                <p class="text-xs text-ink-subtle">latest shown below{{ count($recent) === 5 ? ' (5 most recent)' : '' }}</p>
            @else
                <p class="mt-1 text-sm text-ink-muted">You don't have access to the reports.</p>
            @endif
        </x-ui.card>
    </div>

    <x-ui.with-aside>
        <x-ui.card title="Map" icon="map">
            <x-ui.map :points="$points" label="Parking places, reports and the vehicle's position" :fit="true" height="h-[30rem]" />
            <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-subtle" aria-hidden="true">
                <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-place align-middle"></span>Assigned parking place</span>
                <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-vehicle align-middle"></span>Vehicle now</span>
                @if ($canReports)<span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-report align-middle"></span>Where the driver reported parking</span>@endif
            </p>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Assigned places" icon="parking">
                @forelse ($assignments as $assignment)
                    <div wire:key="a-{{ $assignment->id }}" @class(['border-t border-line pt-3 mt-3' => ! $loop->first])>
                        <p class="text-xs text-ink-subtle">{{ $assignment->parking_type === 'multiple' ? 'Multiple places' : 'Fixed place' }} · since {{ \Illuminate\Support\Carbon::parse($assignment->created_at)->format('d-m-Y') }}</p>
                        <ul class="mt-1.5 space-y-1 text-sm">
                            @foreach ($assignment->places as $place)
                                <li class="flex justify-between gap-2"><span class="text-ink">{{ $place->location_name }}</span><span class="shrink-0 text-xs text-ink-subtle">{{ $place->type_label }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-sm text-ink-subtle">No parking place assigned, so its parking can't be checked.</p>
                @endforelse
                @if (count($assignments) > 1)
                    <x-ui.alert tone="warning" class="mt-3">This vehicle has {{ count($assignments) }} assignments (the old system allowed it). Remove the extra one from the assignment list.</x-ui.alert>
                @endif
            </x-ui.card>

            @if ($canReports)
                <x-ui.card title="Latest last-parking reports" icon="clipboard">
                    @forelse ($recent as $report)
                        <a wire:key="r-{{ $report->park_id }}" @if ($canOpenReports) href="{{ route('parking.reports.show', $report->park_id) }}" @endif
                           @class(['mb-2 flex gap-3 rounded-lg border border-line p-2', 'transition-colors hover:border-line-strong hover:bg-surface-muted' => $canOpenReports])>
                            @if ($report->photo && $canOpenReports)
                                <img src="{{ route('parking.reports.photo', $report->park_id) }}" alt="Parking photo" loading="lazy" class="h-14 w-14 shrink-0 rounded-md object-cover" x-data x-on:error="$el.remove()">
                            @endif
                            <span class="min-w-0 text-sm">
                                <span class="flex items-center gap-2"><span class="tabular-nums text-ink">{{ \Illuminate\Support\Carbon::parse($report->added_date)->format('d-m-Y H:i') }}</span><x-ui.badge :tone="$stateTones[$report->state]">{{ ucfirst($report->state) }}</x-ui.badge></span>
                                <span class="block truncate text-xs text-ink-subtle">{{ $report->parking_type_name ?? '—' }}{{ $report->any_other_name ? ' · '.$report->any_other_name : '' }}</span>
                            </span>
                        </a>
                    @empty
                        <p class="text-sm text-ink-subtle">No reports from the driver app yet.</p>
                    @endforelse
                </x-ui.card>
            @endif
        </x-slot:aside>
    </x-ui.with-aside>
</div>
