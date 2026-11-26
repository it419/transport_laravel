@php use App\Livewire\Fuel\Consumption; use Illuminate\Support\Carbon; @endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fuel & Billing' => null, 'Fuel Management' => route('managements.show', '51'), 'Fuel entries' => route('fuel.entries.index'), 'Monthly consumption' => null]"
                      title="Monthly consumption" description="Litres issued each month at your stations, by vehicle, generator and department.">
        <x-ui.button variant="secondary" icon="arrow-up-right" :href="route('fuel.consumption.csv', ['year' => $chosen])">Export CSV</x-ui.button>
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-52" wire:model.live="year" :options="$years" aria-label="Financial year" />
            <span class="text-xs text-ink-subtle">
                Total {{ number_format($report['total'], 2) }} L.
                @if ($report['skipped'] > 0)
                    {{ $report['skipped'] }} {{ $report['skipped'] === 1 ? 'entry was' : 'entries were' }} not added: the litres are not a plain number or above the limit (a vehicle {{ \App\Queries\Fuel\FuelQuery::VEHICLE_MAX }} L, others the tank).
                @endif
            </span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Name</th>
                @foreach ($report['months'] as $month)
                    <th scope="col" class="whitespace-nowrap text-right">{{ Carbon::createFromFormat('!Y-m', $month)->format('M Y') }}</th>
                @endforeach
                <th scope="col" class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr wire:key="use-{{ $loop->index }}">
                    <td class="whitespace-nowrap"><span class="font-medium">{{ $row['name'] }}</span> <span class="text-xs text-ink-subtle">{{ $row['kind'] }}</span></td>
                    @foreach ($report['months'] as $month)
                        <td class="text-right tabular-nums text-ink-muted">{{ Consumption::amount($row['by_month'][$month] ?? null) }}</td>
                    @endforeach
                    <td class="text-right tabular-nums font-medium">{{ Consumption::amount($row['total']) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ count($report['months']) + 2 }}"><x-ui.empty-state icon="fuel" title="No fuel issued in this year">Choose another year.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</div>
