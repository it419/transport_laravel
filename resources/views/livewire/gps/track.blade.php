@php
    $tones = ['moving' => 'success', 'idle' => 'warning', 'offline' => 'danger'];
    $names = ['moving' => 'Moving', 'idle' => 'Stopped', 'offline' => 'Offline'];
@endphp
<div class="space-y-5" wire:poll.15s="refresh">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'All vehicle GPS' => null]" title="All vehicle GPS"
                      description="Each vehicle's latest GPS position. Moving: over 3 km/h; Stopped: online but slower; Offline: the GPS system says so, or no fix for 15 minutes.">
        <label class="inline-flex items-center gap-2 text-sm text-ink-muted">
            <input type="checkbox" wire:model.live="auto" class="h-4 w-4 rounded border-line-strong text-primary-600"> Refresh every 15 s
        </label>
        <x-ui.button variant="secondary" icon="corner-down-left" wire:click="$refresh">Refresh now</x-ui.button>
    </x-ui.page-header>

    @if ($unreadable)
        <x-ui.alert tone="warning">Could not read the GPS database. No vehicles can be shown until it can be read.</x-ui.alert>
    @endif

    <div class="grid grid-cols-3 gap-3 sm:max-w-xl">
        @foreach ($names as $key => $name)
            <button type="button" wire:click="$set('state', '{{ $state === $key ? '' : $key }}')" @class([
                'flex flex-col gap-1 rounded-lg border bg-surface p-3 text-left transition-colors hover:border-line-strong',
                'border-gold-400 ring-1 ring-gold-400/60' => $state === $key, 'border-line' => $state !== $key,
            ]) aria-pressed="{{ $state === $key ? 'true' : 'false' }}">
                <span class="text-[13px] font-medium text-ink-subtle">{{ $name }}</span>
                <span class="text-2xl font-semibold tabular-nums text-ink">{{ number_format($counts[$key]) }}</span>
            </button>
        @endforeach
    </div>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_24rem]">
        <x-ui.google-map :data="$map" label="Vehicles on the map" height="h-[34rem]" />

        <x-ui.card :title="count($devices).' of '.$total.' vehicles'" icon="bus" flush>
            <div class="grid gap-2 border-b border-line p-3">
                <x-ui.input icon="search" type="search" placeholder="Search RC or device…" wire:model.live.debounce.300ms="search" aria-label="Search vehicles" />
                <div class="grid grid-cols-2 gap-2">
                    <x-ui.select wire:model.live="category" placeholder="All categories" :options="$categories" aria-label="Category" />
                    <x-ui.select wire:model.live="academy" placeholder="All academies" :options="$academies" aria-label="Academy" />
                </div>
            </div>
            <ul class="max-h-[27rem] divide-y divide-line overflow-y-auto">
                @forelse ($devices as $d)
                    <li wire:key="trk-{{ $d['id'] }}" class="px-3 py-2">
                        <div class="flex items-start justify-between gap-2">
                            <button type="button" class="min-w-0 text-left" @click="$dispatch('gmap-focus', { id: {{ $d['id'] }} })" @if ($d['lat'] === null) disabled @endif>
                                <span class="block truncate text-sm font-medium text-ink">{{ $d['rc'] }}</span>
                                <span class="block truncate text-xs text-ink-subtle">{{ $d['category'] }}{{ $d['academy'] !== '' ? ' · '.$d['academy'] : '' }}</span>
                            </button>
                            <x-ui.badge :tone="$tones[$d['state']]" dot>{{ $names[$d['state']] }}</x-ui.badge>
                        </div>
                        <p class="mt-1 text-xs text-ink-muted">
                            {{ $d['speed'] !== null ? number_format($d['speed'], 1).' km/h' : 'No position yet' }}
                            @if ($d['ignition'] !== null) · ignition {{ $d['ignition'] ? 'on' : 'off' }} @endif
                            @if ($d['minutes_ago'] !== null) · {{ \App\Services\Gps\GpsReport::ago(max(0, $d['minutes_ago']) * 60) }} @endif
                        </p>
                        @if ($d['address'] !== '')<p class="truncate text-xs text-ink-subtle" title="{{ $d['address'] }}">{{ $d['address'] }}</p>@endif
                        @if ($canLive || $canHistory)
                            <p class="mt-1 flex gap-3 text-xs">
                                @if ($canLive)<a href="{{ route('gps.live', $d['id']) }}" class="text-primary-700 hover:underline dark:text-primary-300">Live</a>@endif
                                @if ($canHistory)<a href="{{ route('gps.history', $d['id']) }}" class="text-primary-700 hover:underline dark:text-primary-300">History</a>@endif
                            </p>
                        @endif
                    </li>
                @empty
                    <li class="p-4 text-sm text-ink-muted">{{ $total === 0 ? 'You have no GPS vehicles. Ask an administrator for GPS access.' : 'No vehicle matches.' }}</li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>
</div>
