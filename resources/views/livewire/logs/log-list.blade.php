@php
    $fmt = fn (?string $d) => $d && strtotime($d) ? date('d-m-Y', strtotime($d)) : '—';
    $fmtTime = fn (?string $d) => $d && strtotime($d) ? date('d-m-Y H:i', strtotime($d)) : '—';
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Reports' => null, 'Log Management' => null, $meta['title'] => null]" :title="$meta['title']" :description="$meta['about']">
        <x-ui.button variant="secondary" icon="file-text" :href="$exportUrl">Export CSV</x-ui.button>
    </x-ui.page-header>

    @if (count($logs) > 1)
        <nav class="flex flex-wrap gap-1 rounded-lg border border-line bg-surface p-1 text-sm" aria-label="Logs">
            @foreach ($logs as $key => $log)
                <a href="{{ route('logs.index', $key) }}" @class(['flex-1 whitespace-nowrap rounded-md px-3 py-1.5 text-center font-medium', 'bg-primary-600 text-white' => $key === $kind, 'text-ink-muted hover:bg-surface-muted' => $key !== $kind])
                   @if ($key === $kind) aria-current="page" @endif>{{ $log['title'] }}</a>
            @endforeach
        </nav>
    @endif

    <x-ui.table>
        <x-slot:toolbar>
            @if ($types !== [])
                <x-ui.select class="w-full sm:w-48" wire:model.live="type" placeholder="All kinds of change" :options="$types" aria-label="Kind of change" />
            @endif
            <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" wire:model.live.debounce.300ms="q" :placeholder="['staff' => 'Search name or employee id…', 'stoppages' => 'Search RC number or stoppage…'][$kind] ?? 'Search RC number…'" aria-label="Search" /></div>
            @foreach ($chosen as $property => $label)
                <span class="inline-flex items-center gap-1 rounded-full border border-line bg-surface-muted py-0.5 pl-2.5 pr-1 text-xs text-ink">{{ $label }}
                    <button type="button" wire:click="$set('{{ $property }}', null)" class="rounded-full p-0.5 hover:bg-surface" aria-label="Remove filter {{ $label }}"><x-ui.icon name="x" class="h-3 w-3" /></button>
                </span>
            @endforeach
            @if ($kind === 'discontinued')
                <x-ui.select class="w-full sm:w-44" wire:model.live="show" :options="['discontinue' => 'Discontinued', 'sold' => 'Sold', 'both' => 'Discontinued and sold']" aria-label="Show" />
            @endif
            @if ($recorders !== [])
                <x-ui.select class="w-full sm:w-48" wire:model.live="by" placeholder="Recorded by anyone" :options="$recorders" aria-label="Recorded by" />
            @endif
            <div class="flex items-center gap-1.5">
                <x-ui.input type="date" class="w-36" wire:model.live="from" aria-label="From date" />
                <span class="text-xs text-ink-subtle">to</span>
                <x-ui.input type="date" class="w-36" wire:model.live="to" aria-label="To date" />
            </div>
            @if ($filtered)
                <button type="button" wire:click="clearFilters" class="text-xs text-primary-700 hover:underline dark:text-primary-300">Clear filters</button>
            @endif
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                @switch($kind)
                    @case('vehicles')
                        <th scope="col">Vehicle</th><th scope="col">Change</th><th scope="col">Changed to</th><th scope="col">When</th><th scope="col">Recorded by</th>
                        @break
                    @case('staff')
                        <th scope="col">Staff</th><th scope="col">Change</th><th scope="col">From</th><th scope="col">To</th><th scope="col">When</th>
                        @break
                    @case('stoppages')
                        <th scope="col">Vehicle</th><th scope="col">Stoppage</th><th scope="col">When</th>
                        @break
                    @case('discontinued')
                        <th scope="col">Vehicle</th><th scope="col">Academy</th><th scope="col">Unassigned</th><th scope="col">Date</th><th scope="col">Remarks</th><th scope="col">Recorded by</th>
                        @break
                @endswitch
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="log-{{ $kind }}-{{ $row->id }}-{{ $rows->firstItem() + $loop->index }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    @switch($kind)
                        @case('vehicles')
                            <td>@include('livewire.logs.rc', ['id' => $row->vehicle_id, 'number' => $row->rc_number])</td>
                            <td><x-ui.badge tone="neutral">{{ $row->type_label }}</x-ui.badge></td>
                            <td class="text-sm">{{ $row->value === null ? 'Not recorded' : ($row->is_date ? $fmt($row->value) : $row->value) }}</td>
                            <td class="whitespace-nowrap text-sm tabular-nums">{{ $fmtTime($row->added_date) }}</td>
                            <td class="text-sm text-ink-muted">{{ $row->by ?? 'Not recorded' }}</td>
                            @break
                        @case('staff')
                            <td class="text-sm">{{ $row->staff_name ?? 'Unknown staff' }}@if ($row->as)<p class="text-xs text-ink-subtle">as {{ strtolower($row->as) }}</p>@endif</td>
                            <td><x-ui.badge tone="neutral">{{ $row->type_label }}</x-ui.badge></td>
                            <td class="text-sm">@if ($row->old_vehicle_id)@include('livewire.logs.rc', ['id' => $row->old_vehicle_id, 'number' => $row->old])@else{{ $row->old ?? '—' }}@endif</td>
                            <td class="text-sm">@if ($row->new_vehicle_id)@include('livewire.logs.rc', ['id' => $row->new_vehicle_id, 'number' => $row->new])@else{{ $row->new ?? '—' }}@endif</td>
                            <td class="whitespace-nowrap text-sm tabular-nums">{{ $fmtTime($row->added_date) }}</td>
                            @break
                        @case('stoppages')
                            <td>@include('livewire.logs.rc', ['id' => $row->vehicle_id, 'number' => $row->rc_number])</td>
                            <td class="text-sm">{{ $row->stoppage_name ?? 'Unknown stoppage' }}</td>
                            <td class="whitespace-nowrap text-sm tabular-nums">{{ $fmtTime($row->added_date) }}</td>
                            @break
                        @case('discontinued')
                            <td>@include('livewire.logs.rc', ['id' => $row->vehicle_id, 'number' => $row->rc_number])@if ($row->type !== 'discontinue')<p><x-ui.badge tone="neutral">{{ $row->kind_label }}</x-ui.badge></p>@endif</td>
                            <td class="text-sm">{{ $row->academy ?? '—' }}</td>
                            <td class="text-sm">
                                @forelse (array_filter(['Driver' => $row->driver, 'Conductor' => $row->conductor, 'Vendor' => $row->vendor]) as $who => $name)
                                    <span class="block"><span class="text-xs text-ink-subtle">{{ $who }}</span> {{ $name }}</span>
                                @empty
                                    <span class="text-ink-subtle">—</span>
                                @endforelse
                            </td>
                            <td class="whitespace-nowrap text-sm tabular-nums">
                                @if ($row->date){{ $fmt($row->date) }}@elseif ($row->date_typed){{ $row->date_typed }} <span class="text-xs text-ink-subtle">as typed</span>@else — @endif
                            </td>
                            <td class="max-w-xs text-sm text-ink-muted"><span class="line-clamp-2">{{ trim((string) $row->remarks) ?: '—' }}</span></td>
                            <td class="text-sm text-ink-muted">{{ $row->by ?? 'Not recorded' }}</td>
                            @break
                    @endswitch
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="clipboard" title="Nothing in this log">{{ $filtered ? 'No entry matches these filters.' : 'Entries appear here as changes are recorded.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                @if (in_array($kind, ['staff', 'stoppages'], true))
                    <p class="text-xs text-ink-subtle">The old system doesn't record who made these changes.</p>
                @endif
                <x-ui.pagination :paginator="$rows" />
            </div>
        </x-slot:footer>
    </x-ui.table>
</div>
