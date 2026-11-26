@php use App\Queries\Fuel\FuelQuery; @endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fuel & Billing' => null, 'Fuel Management' => route('managements.show', '51'), 'Fuel entries' => route('fuel.entries.index'), 'Mileage' => null]"
                      title="Mileage per vehicle" description="Kilometres per litre from each vehicle's fills at your stations; vehicles far below their usual mileage first." />

    <x-ui.alert tone="info" title="How it is worked out">
        Fills are taken in date order. Two fills whose odometers are numbers 1–{{ number_format(FuelQuery::INTERVAL_MAX_KM) }} km apart make an interval:
        the km driven divided by every litre put in after the first of them (fills without an odometer, at the same odometer, or with a mistyped one included).
        An odometer out of range counts as mistyped when the next fill continues from the previous one. Litres that are not a plain number or above {{ FuelQuery::VEHICLE_MAX }} L are unknown, so the count starts again after them.
        The average is all km divided by all litres; a vehicle is "Below usual" when its last interval is under {{ (int) (FuelQuery::FLAG_SHARE * 100) }}% of its average (3 or more intervals).
    </x-ui.alert>

    <x-ui.table>
        <thead>
            <tr>
                <th scope="col">Vehicle</th>
                <th scope="col" class="text-right">Intervals</th>
                <th scope="col" class="text-right">Km</th>
                <th scope="col" class="text-right">Litres</th>
                <th scope="col" class="text-right">Average km/l</th>
                <th scope="col" class="text-right">Last km/l</th>
                <th scope="col"><span class="sr-only">Flag</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr wire:key="mileage-{{ $row['vehicle_id'] }}">
                    <td class="font-medium">{{ $row['rc_number'] ?: 'Vehicle '.$row['vehicle_id'] }}</td>
                    <td class="text-right tabular-nums">{{ $row['intervals'] }}</td>
                    <td class="text-right tabular-nums">{{ number_format($row['km']) }}</td>
                    <td class="text-right tabular-nums">{{ number_format($row['litres'], 2) }}</td>
                    <td class="text-right tabular-nums font-medium">{{ number_format($row['average'], 2) }}</td>
                    <td class="text-right tabular-nums">{{ number_format($row['last'], 2) }}</td>
                    <td class="w-px whitespace-nowrap">@if ($row['flagged'])<x-ui.badge tone="warning" dot>Below usual</x-ui.badge>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="chart" title="No mileage yet">A vehicle needs two fills with odometer readings.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</div>
