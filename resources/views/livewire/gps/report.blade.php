@php
    $tones = ['moving' => 'success', 'online' => 'success', 'online_idle' => 'warning', 'offline' => 'danger', 'no_gps' => 'neutral', 'not_installed' => 'neutral'];
    $labels = \App\Services\Gps\GpsReport::STATUSES;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'GPS report' => null]" title="GPS report"
                      description="Every active Trust Owned vehicle and its GPS device. Today means since midnight: Online = sent a position today; Not Moving = online today but its last GPS fix is older; Offline = nothing since before today.">
        <x-ui.button variant="secondary" icon="external-link" :href="$csvUrl">Download CSV</x-ui.button>
    </x-ui.page-header>

    @if ($unreadable)
        <x-ui.alert tone="warning">Could not read the GPS database. Vehicles show as GPS Not Installed until it can be read.</x-ui.alert>
    @endif

    @if ($noScope)
        <x-ui.empty-state icon="shield-check" title="You have no GPS vehicles">Ask an administrator to give you GPS access to the vehicles you look after.</x-ui.empty-state>
    @else
        {{-- Status cards: the whole breakdown for the zone/academy/sub type chosen; a click filters the list --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
            @foreach ($labels as $key => $label)
                <button type="button" wire:click="$set('status', '{{ $status === $key ? '' : $key }}')" @class([
                    'flex flex-col gap-1 rounded-lg border bg-surface p-3 text-left transition-colors hover:border-line-strong',
                    'border-gold-400 ring-1 ring-gold-400/60' => $status === $key, 'border-line' => $status !== $key,
                ]) aria-pressed="{{ $status === $key ? 'true' : 'false' }}">
                    <span class="text-[13px] font-medium text-ink-subtle">{{ $label }}</span>
                    <span class="text-2xl font-semibold tabular-nums text-ink">{{ number_format($counts[$key]) }}</span>
                </button>
            @endforeach
        </div>

        <x-ui.table>
            <x-slot:toolbar>
                <x-ui.select class="w-full sm:w-44" wire:model.live="zone" placeholder="All zones" :options="$zones" aria-label="Zone" />
                <x-ui.select class="w-full sm:w-56" wire:model.live="academy" placeholder="All academies" :options="$academies" aria-label="Academy" />
                <x-ui.select class="w-full sm:w-48" wire:model.live="subType" placeholder="All sub types" :options="$subTypes" aria-label="Vehicle sub type" />
                <x-ui.select class="w-full sm:w-56" wire:model.live="status" placeholder="All statuses" :options="$labels + ['not_reporting' => 'Not reporting today (offline + no GPS)']" aria-label="Status" />
                <span class="ml-auto text-sm text-ink-muted">{{ count($rows) }} {{ count($rows) === 1 ? 'vehicle' : 'vehicles' }}</span>
            </x-slot:toolbar>
            <thead>
                <tr>
                    <th scope="col" class="w-12">#</th>
                    <th scope="col">Vehicle</th>
                    <th scope="col">Driver</th>
                    <th scope="col">Last bill</th>
                    <th scope="col">GPS device</th>
                    <th scope="col" class="num">Speed</th>
                    <th scope="col">Device time / fix</th>
                    <th scope="col">Last position</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody wire:loading.class="opacity-60">
                @forelse ($rows as $r)
                    @php($d = $r['device'])
                    <tr wire:key="gpsr-{{ $r['vehicle_id'] }}">
                        <td class="tabular-nums text-ink-subtle">{{ $loop->iteration }}</td>
                        <td>
                            @if ($d && $canLive && ! $d['disabled'])
                                <a href="{{ route('gps.live', $d['id']) }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">{{ $r['rc_number'] }}</a>
                            @else
                                <span class="font-medium">{{ $r['rc_number'] }}</span>
                            @endif
                            <p class="text-xs text-ink-subtle">{{ $r['academy'] }}{{ $r['sub_type'] !== '' ? ' · '.$r['sub_type'] : '' }}</p>
                        </td>
                        <td>
                            @if ($r['driver_name'] !== '')
                                {{ $r['driver_name'] }}
                                @if ($r['driver_active'] === false)<x-ui.badge tone="warning" class="ml-1">Discontinued</x-ui.badge>@endif
                                <p class="text-xs tabular-nums text-ink-subtle">{{ $r['driver_mobile'] }}</p>
                            @else
                                <span class="text-ink-subtle">—</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($r['last_bill'])
                                <span class="tabular-nums">{{ \Illuminate\Support\Carbon::parse($r['last_bill']['date'])->format('d-m-Y') }}</span>
                                <p class="text-xs text-ink-subtle">
                                    @if ($canBill)
                                        <a href="{{ route('sso.to-legacy', ['path' => 'trustvehicle/view_trust_vehicle/'.$r['last_bill']['id']]) }}" class="hover:underline">{{ $r['last_bill']['work_type'] ?: 'Bill' }} #{{ $r['last_bill']['id'] }}</a>
                                    @else
                                        {{ $r['last_bill']['work_type'] }}
                                    @endif
                                </p>
                            @else
                                <span class="text-ink-subtle">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($d)
                                {{ $d['name'] }}
                                @if ($d['disabled'])<x-ui.badge tone="neutral" class="ml-1">Disabled</x-ui.badge>@endif
                                <p class="text-xs tabular-nums text-ink-subtle">
                                    @if ($d['linked_by'] === 'rc')
                                        matched by RC ({{ $r['vehicle_imei'] !== '' ? 'IMEI '.$r['vehicle_imei'].' matches no device' : 'no IMEI saved' }})
                                    @else
                                        IMEI {{ $r['vehicle_imei'] }}
                                    @endif
                                </p>
                                @if ($r['imei_shared'] > 1)<p class="text-xs text-amber-700 dark:text-amber-300">Same IMEI on {{ $r['imei_shared'] }} vehicles</p>@endif
                                @if ($r['devices_on_vehicle'] > 1)<p class="text-xs text-amber-700 dark:text-amber-300">{{ $r['devices_on_vehicle'] }} devices link to this vehicle</p>@endif
                            @else
                                @if ($r['imei_shared'] > 1)
                                    <span class="text-amber-700 dark:text-amber-300">Same IMEI on {{ $r['imei_shared'] }} vehicles: its device is on another one</span>
                                @else
                                    <span class="text-ink-subtle">{{ $r['vehicle_imei'] !== '' ? 'IMEI '.$r['vehicle_imei'].': no such device' : 'No IMEI saved' }}</span>
                                @endif
                            @endif
                        </td>
                        <td class="num">{{ $d && $d['speed'] !== null ? number_format($d['speed'], 1).' km/h' : '—' }}</td>
                        <td class="whitespace-nowrap text-xs tabular-nums text-ink-muted">
                            @if ($d && ($d['devicetime'] !== '' || $d['fixtime'] !== ''))
                                {{ $d['devicetime'] ?: '—' }}<br>{{ $d['fixtime'] ?: '—' }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-xs">
                            @if ($d && $d['latitude'] !== null)
                                <span class="tabular-nums text-ink-muted">{{ number_format($d['latitude'], 5) }}, {{ number_format($d['longitude'], 5) }}</span>
                                <p class="text-ink-subtle">{{ $d['ago'] }}</p>
                            @endif
                            @if ($d && $d['contact_ago'] !== '')
                                <p class="text-ink-subtle" title="Last time the device connected to the GPS server">Last contact {{ $d['contact_ago'] }}</p>
                            @endif
                        </td>
                        <td><x-ui.badge :tone="$tones[$r['status']]" dot>{{ $labels[$r['status']] }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-ui.empty-state icon="bus" title="No vehicle matches">Try another filter.</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>

        @if ($unmatched && ($unmatched['devices'] !== [] || $unmatched['vehicles'] !== [] || $unmatched['placeholders'] !== []))
            <x-ui.card title="Not linked" icon="alert-triangle">
                <p class="text-sm text-ink-muted">A device is linked to the vehicle whose IMEI equals the device's IMEI, else to the vehicle whose RC is in the device's name. Fix the IMEI on the vehicle, or the device's name in the GPS system.</p>
                <div class="mt-4 grid gap-6 lg:grid-cols-2">
                    <div>
                        <h3 class="text-sm font-semibold text-ink">Devices linked to no vehicle ({{ count($unmatched['devices']) }})</h3>
                        <ul class="mt-2 max-h-72 divide-y divide-line overflow-y-auto rounded-lg border border-line">
                            @forelse ($unmatched['devices'] as $device)
                                <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm"><span class="text-ink">{{ $device['name'] }}</span><span class="text-xs tabular-nums text-ink-subtle">IMEI {{ $device['uniqueid'] }}{{ $device['disabled'] ? ' · disabled' : '' }}</span></li>
                            @empty
                                <li class="px-3 py-2 text-sm text-ink-muted">None.</li>
                            @endforelse
                        </ul>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-ink">Vehicles whose IMEI matches no device ({{ count($unmatched['vehicles']) }})</h3>
                        <ul class="mt-2 max-h-72 divide-y divide-line overflow-y-auto rounded-lg border border-line">
                            @forelse ($unmatched['vehicles'] as $vehicle)
                                <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm"><span class="tabular-nums text-ink">{{ $vehicle->rc_number }}</span><span class="text-xs tabular-nums text-ink-subtle">IMEI {{ $vehicle->gps_imei_number }}</span></li>
                            @empty
                                <li class="px-3 py-2 text-sm text-ink-muted">None.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
                @if ($unmatched['placeholders'] !== [])
                    <p class="mt-4 text-sm text-ink-muted">{{ count($unmatched['placeholders']) }} {{ count($unmatched['placeholders']) === 1 ? 'vehicle has' : 'vehicles have' }} a placeholder instead of an IMEI ({{ collect($unmatched['placeholders'])->pluck('gps_imei_number')->unique()->take(5)->implode(', ') }}):
                        <span class="tabular-nums text-ink">{{ collect($unmatched['placeholders'])->pluck('rc_number')->implode(', ') }}</span></p>
                @endif
            </x-ui.card>
        @endif
    @endif
</div>
