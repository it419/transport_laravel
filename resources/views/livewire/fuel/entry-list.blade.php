@php use App\Livewire\Fuel\EntryList; use App\Queries\Fuel\FuelQuery; use Illuminate\Support\Carbon; @endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fuel & Billing' => null, 'Fuel Management' => route('managements.show', '51'), 'Fuel entries' => null]" title="Fuel entries"
                      description="Fuel received into the tanks and issued to vehicles, generators and departments, newest first. Only your stations are shown.">
        <x-ui.button variant="secondary" icon="chart" :href="route('fuel.mileage')">Mileage</x-ui.button>
        <x-ui.button variant="secondary" icon="calendar-check" :href="route('fuel.consumption')">Monthly consumption</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="fuel" :href="route('fuel.entries.create')">Record fuel</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-40" wire:model.live="type" placeholder="Receive and issue" :options="FuelQuery::TYPES" aria-label="Entry type" />
            <x-ui.select class="w-full sm:w-48" wire:model.live="issueTo" placeholder="Issued to anyone" :options="FuelQuery::ISSUE_TO" aria-label="Issued to" />
            @if (count($stations) > 1)
                <x-ui.select class="w-full sm:w-52" wire:model.live="station" placeholder="All stations" :options="$stations" aria-label="Station" />
            @endif
            <x-ui.select class="w-full sm:w-28" wire:model.live="year" placeholder="Any year" :options="$years" aria-label="Year" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="month" placeholder="Any month" :options="$months" aria-label="Month" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Date</th>
                <th scope="col">Entry</th>
                <th scope="col">To</th>
                <th scope="col" class="text-right">Litres</th>
                <th scope="col">Meter / reference</th>
                <th scope="col" class="text-right">Amount</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php $receive = (string) $row->issue_type === '1'; @endphp
                <tr wire:key="fuel-{{ $row->issue_id }}">
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $row->added_date ? Carbon::parse($row->added_date)->format('d M Y, H:i') : '—' }}</td>
                    <td class="whitespace-nowrap">
                        @if ($receive)
                            <x-ui.badge tone="primary">Received</x-ui.badge>
                        @else
                            <x-ui.badge tone="neutral">Issued</x-ui.badge>
                        @endif
                        <span class="text-xs text-ink-subtle">{{ FuelQuery::FUELS[$row->fuel_type] ?? $row->fuel_type }}{{ count($stations) > 1 ? ' · '.$row->station_name : '' }}</span>
                    </td>
                    <td>
                        @if ($receive)
                            <span class="text-ink-subtle">Into the tank</span>
                        @else
                            {{ $row->rc_number ?: ($row->engine_no ?: ($row->department ? \App\Queries\Tour\TourQuery::clean($row->department) : '—')) }}
                            <div class="text-xs text-ink-subtle">{{ FuelQuery::ISSUE_TO[$row->issue_to] ?? ($row->vehicle_id ? 'Vehicle' : 'Not recorded') }}</div>
                        @endif
                    </td>
                    <td class="text-right tabular-nums font-medium">{{ EntryList::litres($receive ? $row->qty_receive : $row->qty_issue) }}</td>
                    <td class="max-w-56 truncate tabular-nums text-ink-muted" title="{{ $row->odo_meter_reading }}">{{ $row->odo_meter_reading ?: '—' }}</td>
                    <td class="text-right tabular-nums">{{ $receive ? \App\Queries\Tour\TourQuery::money($row->amount) : '' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if (! $receive)
                            <x-ui.button size="sm" variant="secondary" :href="route('fuel.entries.voucher', $row->issue_id)" target="_blank" rel="noopener">Voucher</x-ui.button>
                        @endif
                        @if ($canEdit)
                            <x-ui.button size="sm" variant="secondary" :href="route('fuel.entries.edit', $row->issue_id)">Edit</x-ui.button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="fuel" title="No fuel entries">{{ $type !== '' || $issueTo !== '' || $year || $month ? 'Try another filter.' : 'Receipts and issues appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
