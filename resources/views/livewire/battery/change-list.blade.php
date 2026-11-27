<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), 'Batteries' => route('battery.index'), 'Changes' => null]" title="Battery changes"
                      description="Every battery taken off a vehicle of your academies, newest first, with a printable voucher for each change." />

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-48" wire:model.live="vehicle" placeholder="Every vehicle" :options="$vehicles" aria-label="Vehicle" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Vehicle</th>
                <th scope="col">Academy</th>
                <th scope="col">Battery taken off</th>
                <th scope="col">Serial number</th>
                <th scope="col" class="text-right">Odometer</th>
                <th scope="col">Purchased</th>
                <th scope="col">Changed</th>
                <th scope="col"><span class="sr-only">Voucher</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $l)
                <tr wire:key="change-{{ $l->id }}">
                    <td class="font-medium">{{ $l->rc_number }}</td>
                    <td class="text-ink-muted">{{ $l->academy ?? 'NA' }}</td>
                    <td>{{ $l->battery_model ?? 'NA' }} <span class="text-ink-subtle">· {{ $l->battery_make ?? 'NA' }}</span></td>
                    <td class="tabular-nums">{{ $l->battery_serial_number ?: 'NA' }}</td>
                    <td class="text-right tabular-nums text-ink-muted">{{ $l->odo_meter }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $l->purchase_date ?: '—' }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ \Illuminate\Support\Carbon::parse($l->updated_at)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <a href="{{ route('battery.voucher', $l->id) }}" target="_blank" class="text-sm font-medium text-primary-700 hover:underline dark:text-primary-300">Voucher</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="clipboard" title="No battery changes">{{ $vehicle ? 'This vehicle has no change yet.' : 'Batteries changed on your vehicles appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
