@php($bands = \App\Livewire\Battery\OldBatteries::BANDS)
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), 'Batteries' => route('battery.index'), 'Old batteries' => null]" title="Old batteries"
                      description="Active batteries of your academies by age, from their purchase date. 1.5 years is the old system's rule: a younger battery needs a reason to be changed.">
        <x-ui.button variant="secondary" icon="file-text" :href="route('battery.old.export', $exportQuery)">CSV</x-ui.button>
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-3">
        @foreach ($bands as $key => $label)
            <button type="button" wire:click="$set('band', '{{ $key }}')" class="text-left">
                <x-ui.stat :label="$label" :value="number_format($counts[$key])" :class="$band === $key ? 'ring-2 ring-primary-500' : ''">
                    {{ match ($key) { '18m' => 'bought 1.5 years (547.5 days) ago or earlier', '3y' => 'bought on or before '.now()->subYears(3)->format('d-m-Y'), default => 'the purchase date is empty or unreadable' } }}
                </x-ui.stat>
            </button>
        @endforeach
    </div>

    <x-ui.table>
        <x-slot:toolbar>
            <h2 class="text-sm font-semibold text-ink">{{ $bands[$band] }}</h2>
            @if (count($academies) > 1)
                <x-ui.select class="w-full sm:w-48" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            @endif
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Vehicle</th>
                <th scope="col">Academy</th>
                <th scope="col">Model · make</th>
                <th scope="col">Serial number</th>
                <th scope="col">Purchased</th>
                <th scope="col" class="text-right">Age</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $b)
                <tr wire:key="old-{{ $b->battery_id }}">
                    <td class="font-medium"><a href="{{ route('battery.show', $b->battery_id) }}" class="hover:underline">{{ $b->rc_number }}</a></td>
                    <td class="text-ink-muted">{{ $b->academy ?? 'NA' }}</td>
                    <td>{{ $b->battery_model ?? 'NA' }} <span class="text-ink-subtle">· {{ $b->battery_make ?? 'NA' }}</span></td>
                    <td class="tabular-nums">{{ $b->battery_serial_number ?: 'NA' }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $b->purchase_date ?: '—' }}</td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ $b->age_days !== null ? number_format((int) $b->age_days / 365, 1).' years' : '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <a href="{{ route('battery.show', $b->battery_id) }}" class="text-sm font-medium text-primary-700 hover:underline dark:text-primary-300">Open</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="calendar-check" title="No batteries in this group">{{ $academy ? 'Try another academy.' : 'None of your active batteries falls in this group.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
