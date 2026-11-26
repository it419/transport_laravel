@php
    $tones = ['vehicle' => 'info', 'staff' => 'neutral', 'stoppage' => 'neutral', 'discontinued' => 'danger'];
    $fmtTime = fn (?string $d) => $d && strtotime($d) ? (strlen($d) > 10 ? date('d-m-Y H:i', strtotime($d)) : date('d-m-Y', strtotime($d))) : '—';
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Reports' => null, 'Log Management' => route('logs.index', 'vehicles'), ($vehicle->rc_number ?? 'Vehicle') => null]"
                      :title="'History of '.($vehicle->rc_number ?? 'vehicle #'.$vehicleId)"
                      :description="implode(' · ', array_filter([$vehicle->maker_model, $vehicle->category_name, $vehicle->academy, (int) $vehicle->status !== 1 ? 'Inactive' : null]))">
        <x-ui.button variant="secondary" icon="file-text" :href="route('logs.timeline.export', ['vehicle' => $vehicleId] + array_filter(['kind' => $kind, 'from' => $from, 'to' => $to]))">Export CSV</x-ui.button>
    </x-ui.page-header>

    <x-ui.with-aside>
        <x-ui.card>
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <x-ui.select class="w-full sm:w-52" wire:model.live="kind" placeholder="Every kind of entry" :options="$kinds" aria-label="Kind of entry" />
                <div class="flex items-center gap-1.5">
                    <x-ui.input type="date" class="w-36" wire:model.live="from" aria-label="From date" />
                    <span class="text-xs text-ink-subtle">to</span>
                    <x-ui.input type="date" class="w-36" wire:model.live="to" aria-label="To date" />
                </div>
                <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
            </div>

            @if ($events === [])
                <x-ui.empty-state icon="clipboard" title="No entries">{{ $kind !== '' || $from !== '' || $to !== '' ? 'Nothing matches these filters.' : 'No log has recorded anything for this vehicle.' }}</x-ui.empty-state>
            @else
                <ol class="relative space-y-4 border-l border-line pl-6" data-testid="timeline">
                    @foreach ($events as $event)
                        <li wire:key="ev-{{ $loop->index }}-{{ $event->at }}" class="relative">
                            <span class="absolute -left-[1.94rem] top-1.5 h-3 w-3 rounded-full border-2 border-surface bg-primary-600"></span>
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <span class="text-sm tabular-nums text-ink-subtle">{{ $fmtTime($event->at) }}</span>
                                <x-ui.badge :tone="$tones[$event->kind]">{{ $kinds[$event->kind] }}</x-ui.badge>
                                <span class="text-sm font-medium text-ink">{{ $event->title }}</span>
                            </div>
                            <p class="mt-1 whitespace-pre-line text-sm text-ink-muted">{{ $event->detail }}</p>
                            @if ($event->by)<p class="mt-0.5 text-xs text-ink-subtle">Recorded by {{ $event->by }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="In this history" icon="clipboard">
                <dl class="space-y-1.5 text-sm">
                    @foreach ($kinds as $key => $label)
                        <div class="flex justify-between gap-2"><dt class="text-ink-muted">{{ $label }}</dt><dd class="tabular-nums text-ink">{{ $counts[$key] }}</dd></div>
                    @endforeach
                </dl>
                @if ($first)
                    <p class="mt-3 border-t border-line pt-3 text-xs text-ink-subtle">Earliest entry: {{ $fmtTime($first) }}{{ $from !== '' || $to !== '' ? ' (within the dates chosen)' : '' }}.</p>
                @endif
            </x-ui.card>
            <x-ui.card title="Where this comes from" icon="info">
                <p class="text-sm text-ink-muted">The vehicle log, the staff log (drivers and conductors taken off or put on this vehicle), the stoppage log and the discontinued vehicles list. "Recorded by" is shown where the old system kept it.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
