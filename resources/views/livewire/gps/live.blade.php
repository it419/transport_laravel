@php
    $tones = ['moving' => 'success', 'idle' => 'warning', 'offline' => 'danger'];
    $names = ['moving' => 'Moving', 'idle' => 'Stopped', 'offline' => 'Offline'];
@endphp
<div class="space-y-5" wire:poll.4s="tick">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'All vehicle GPS' => route('gps.track'), $d['rc'] => null]"
                      :title="$d['rc']" :description="'Live position, refreshed every '.($poll === '4s' ? '4 seconds while moving' : '15 seconds').'.'">
        <x-ui.badge :tone="$tones[$d['state']]" dot>{{ $names[$d['state']] }}</x-ui.badge>
        @if ($canHistory)
            <x-ui.button variant="secondary" icon="calendar-check" :href="route('gps.history', $d['id'])">History</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.with-aside>
        <x-ui.google-map :data="$map" :label="'Position of '.$d['rc']" height="h-[34rem]" :zoom="15" />

        <x-slot:aside>
            <x-ui.card title="Now" icon="map-pin">
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-ink-subtle">Speed</dt><dd class="text-xl font-semibold tabular-nums text-ink">{{ $d['speed'] !== null ? number_format($d['speed'], 1) : '—' }} <span class="text-sm font-normal">km/h</span></dd></div>
                    <div><dt class="text-ink-subtle">Ignition</dt><dd class="text-xl font-semibold text-ink">{{ $d['ignition'] === null ? '—' : ($d['ignition'] ? 'On' : 'Off') }}</dd></div>
                    <div class="col-span-2"><dt class="text-ink-subtle">Last fix</dt><dd class="tabular-nums text-ink">{{ $d['fix_time'] ?: '—' }}{{ $d['minutes_ago'] !== null ? ' ('.\App\Services\Gps\GpsReport::ago(max(0, $d['minutes_ago']) * 60).')' : '' }}</dd></div>
                    <div class="col-span-2"><dt class="text-ink-subtle">Where</dt><dd class="text-ink">{{ $d['address'] ?: ($d['lat'] !== null ? number_format($d['lat'], 5).', '.number_format($d['lng'], 5) : 'No position yet') }}</dd></div>
                    <div class="col-span-2"><dt class="text-ink-subtle">Vehicle</dt><dd class="text-ink">{{ $d['category'] }}{{ $d['academy'] !== '' ? ' · '.$d['academy'] : '' }}</dd></div>
                    <div class="col-span-2"><dt class="text-ink-subtle">GPS device</dt><dd class="text-ink">{{ $d['name'] }}</dd></div>
                </dl>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
