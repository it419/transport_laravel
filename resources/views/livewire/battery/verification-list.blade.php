@php($verdicts = ['match' => ['Match', 'success'], 'different' => ['Different', 'danger'], 'none' => ['No active battery', 'warning']])
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), 'Batteries' => route('battery.index'), 'Verification' => null]" title="Battery verification"
                      description="Checks made with the mobile app: the serial number seen on the vehicle, compared with the battery registered for it (case, spaces and dashes ignored)." />

    <div class="grid gap-4 sm:grid-cols-3">
        @foreach ($verdicts as $key => [$label, $tone])
            <button type="button" wire:click="$set('verdict', '{{ $verdict === $key ? '' : $key }}')" class="text-left">
                <x-ui.stat :label="$label" :value="number_format($counts[$key])" :class="$verdict === $key ? 'ring-2 ring-primary-500' : ''">
                    {{ match ($key) { 'match' => 'the serial seen is the registered battery', 'different' => 'another serial than the registered battery', default => 'the vehicle has no active battery' } }}
                </x-ui.stat>
            </button>
        @endforeach
    </div>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-48" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-44" wire:model.live="verdict" placeholder="Every result" :options="array_map(fn ($v) => $v[0], $verdicts)" aria-label="Result" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Checked</th>
                <th scope="col">Vehicle</th>
                <th scope="col">Academy</th>
                <th scope="col">Serial seen</th>
                <th scope="col">Registered</th>
                <th scope="col">Result</th>
                <th scope="col">Remarks</th>
                <th scope="col"><span class="sr-only">Photo</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $v)
                <tr wire:key="bv-{{ $v->bv_id }}">
                    <td class="whitespace-nowrap tabular-nums">{{ $v->added_date ? \Illuminate\Support\Carbon::parse($v->added_date)->format('d-m-Y H:i') : '—' }}</td>
                    <td class="font-medium">{{ $v->rc_number ?? 'NA' }}</td>
                    <td class="text-ink-muted">{{ $v->academy ?? 'NA' }}</td>
                    <td class="tabular-nums">{{ $v->battery_serial_number ?: '—' }}</td>
                    <td class="tabular-nums text-ink-muted">{{ $v->registered ?: '—' }}</td>
                    <td><x-ui.badge :tone="$verdicts[$v->verdict][1]" dot>{{ $verdicts[$v->verdict][0] }}</x-ui.badge></td>
                    <td class="text-ink-muted">{{ $v->remarks ?: '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if (trim((string) $v->battery_img) !== '')
                            <a href="{{ route('battery.verification.photo', $v->bv_id) }}" target="_blank" class="text-sm font-medium text-primary-700 hover:underline dark:text-primary-300">Photo</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="shield-check" title="No checks found">{{ $academy || $verdict !== '' ? 'Try another filter.' : 'Checks made with the mobile app appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
