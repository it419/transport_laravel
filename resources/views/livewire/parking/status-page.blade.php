@php
    $tones = ['present' => 'success', 'away' => 'danger', 'stale' => 'warning', 'no_data' => 'neutral', 'no_gps' => 'neutral', 'no_location' => 'warning'];
    $notes = [
        'present' => 'Within 100 m of one of its places.',
        'away' => 'GPS fresh, but more than 100 m from all its places.',
        'stale' => 'Away, but the GPS position is over 24 hours old.',
        'no_data' => 'GPS fitted, but no position received.',
        'no_gps' => 'No GPS device recorded for the vehicle.',
        'no_location' => 'No parking place assigned.',
    ];
    $colours = ['present' => 'text-emerald-700 dark:text-emerald-300', 'away' => 'text-red-700 dark:text-red-300', 'stale' => 'text-amber-700 dark:text-amber-300', 'no_location' => 'text-amber-700 dark:text-amber-300'];
    $distance = fn (?float $m) => $m === null ? '—' : ($m < 1000 ? number_format($m).' m' : number_format($m / 1000, 2).' km');
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Vehicle Parking' => null, 'Parking status' => null]" title="Vehicle parking status"
                      description="Each vehicle's last GPS position against its assigned parking places.">
        <x-ui.button variant="secondary" icon="file-text" :href="route('parking.status.export', array_filter(['category' => $categoryId, 'status' => $status, 'q' => $search]))">Export CSV</x-ui.button>
    </x-ui.page-header>

    <div class="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
        @foreach ($statuses as $key => [$label, $ci3])
            <button type="button" data-testid="status-{{ $key }}" wire:click="$set('status', '{{ $status === $key ? '' : $key }}')"
                    @class(['flex flex-col items-stretch justify-start rounded-xl border bg-surface p-4 text-left shadow-card hover:border-line-strong', 'border-primary-500 ring-1 ring-primary-500' => $status === $key, 'border-line' => $status !== $key])>
                <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums {{ $figures[$key] > 0 ? ($colours[$key] ?? 'text-ink') : 'text-ink' }}">{{ $figures[$key] }}</span></p>
                <p class="mt-0.5 text-sm font-medium text-ink">{{ $label }}</p>
                <p class="mt-1 text-xs text-ink-subtle">{{ $notes[$key] }}</p>
            </button>
        @endforeach
    </div>

    <x-ui.with-aside>
        <x-ui.table>
            <x-slot:toolbar>
                <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Search RC number…" wire:model.live.debounce.300ms="search" aria-label="Search RC number" /></div>
                <x-ui.select class="w-full sm:w-48" wire:model.live="categoryId" placeholder="All categories" :options="$categories" aria-label="Category" />
                <x-ui.select class="w-full sm:w-48" wire:model.live="status" placeholder="Any status" :options="array_map(fn ($s) => $s[0], $statuses)" aria-label="Status" />
                <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
            </x-slot:toolbar>
            <thead>
                <tr>
                    <th scope="col">Vehicle</th>
                    <th scope="col">Status</th>
                    <th scope="col">Nearest parking place</th>
                    <th scope="col" class="text-right">Distance</th>
                    <th scope="col">Last GPS position</th>
                    <th scope="col"><span class="sr-only">Directions</span></th>
                </tr>
            </thead>
            <tbody wire:loading.class="opacity-60">
                @forelse ($rows as $row)
                    <tr wire:key="st-{{ $row->vehicle_id }}">
                        <td>
                            <a href="{{ route('parking.vehicle', $row->vehicle_id) }}" class="font-medium tabular-nums text-ink hover:underline">{{ $row->rc_number }}</a>
                            <p class="text-xs text-ink-subtle">{{ $row->category ?? '—' }}{{ $row->academy ? ' · '.$row->academy : '' }}</p>
                        </td>
                        <td><x-ui.badge :tone="$tones[$row->status]" dot>{{ $statuses[$row->status][0] }}</x-ui.badge></td>
                        <td class="text-sm">{{ $row->nearest?->location_name ?? '—' }}</td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ $distance($row->metres) }}</td>
                        <td class="max-w-xs text-xs text-ink-muted">
                            @if ($row->gps_at)
                                <span class="tabular-nums">{{ \Illuminate\Support\Carbon::parse($row->gps_at)->format('d-m-Y H:i') }}</span>{{ $row->gps_state ? ' · '.$row->gps_state : '' }}
                                <p class="line-clamp-2">{{ $row->address ?? '' }}</p>
                            @else
                                —
                            @endif
                        </td>
                        <td class="w-px whitespace-nowrap text-right">
                            @if ($row->position)
                                <a href="https://www.google.com/maps/dir/?api=1&origin={{ $row->position[0] }},{{ $row->position[1] }}&destination={{ $row->nearest?->point ? $row->nearest->point[0].','.$row->nearest->point[1] : $row->position[0].','.$row->position[1] }}"
                                   target="_blank" rel="noopener" class="text-xs text-primary-700 hover:underline dark:text-primary-300">Directions</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="parking" title="No vehicles">{{ $noAcademies ? 'No academies are assigned to you, so there are no vehicles to show. Ask an admin to add your academies.' : ($status !== '' || $search !== '' || $categoryId ? 'No vehicle matches these filters.' : 'No active vehicles.') }}</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
            <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
        </x-ui.table>

        <x-slot:aside>
            <x-ui.card title="On the map" icon="map">
                <p class="mb-3 text-xs text-ink-subtle">Positions of the vehicles on this page.</p>
                <x-ui.map :points="$points" label="Vehicle positions on this page" :fit="true" />
                <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-subtle" aria-hidden="true">
                    <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-place align-middle"></span>At parking</span>
                    <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-pick align-middle"></span>Away</span>
                    <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-near align-middle"></span>Not updated in 24 h</span>
                    <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-full bg-map-vehicle align-middle"></span>No place assigned</span>
                </p>
            </x-ui.card>
            <x-ui.card title="How it is worked out" icon="info">
                <p class="text-sm text-ink-muted">A vehicle is at parking when its last GPS position is within 100 m of any of its assigned places. Positions older than 24 hours are shown as not updated.</p>
                @if ($latestGps)
                    <p class="mt-3 border-t border-line pt-3 text-xs text-ink-subtle">Newest GPS position received: <span class="tabular-nums">{{ \Illuminate\Support\Carbon::parse($latestGps)->format('d-m-Y H:i') }}</span></p>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
