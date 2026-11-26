<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Installments Management' => route('managements.show', '37'), 'Advance payments' => null]"
                      title="Advance payments"
                      :description="$recovered ? 'Advances fully recovered, newest first.' : 'Advances to staff, vendors and agencies still being recovered, newest first.'">
        @if ($canEdit)
            <x-ui.button variant="secondary" :href="route('installments.reasons')">Reasons</x-ui.button>
        @endif
        @if ($canExport)
            <x-ui.button variant="secondary" icon="file-text" :href="$report" target="_blank">Report</x-ui.button>
            <x-ui.button variant="secondary" icon="arrow-up-right" :href="$csv">Bank CSV</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="receipt" :href="route('installments.create')">Add advance</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.input class="w-full sm:w-44" type="date" wire:model.live="approvalDate" aria-label="Approval date" title="Approval date" />
            @if ($staffChoices !== [])
                <x-ui.select class="w-full sm:w-48" wire:model.live="staff" placeholder="Every staff member" :options="$staffChoices" aria-label="Staff member" />
            @endif
            <x-ui.select class="w-full sm:w-56" wire:model.live="vendor" placeholder="Every vendor" :options="$vendorChoices" aria-label="Vendor" />
            <label class="inline-flex items-center gap-2 text-sm text-ink-muted">
                <input type="checkbox" wire:model.live="recovered" class="rounded border-line-strong text-primary-600 focus:ring-primary-500"> Recovered
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-ink-muted">
                <input type="checkbox" wire:model.live="waiting" class="rounded border-line-strong text-primary-600 focus:ring-primary-500"> Waiting for approval
            </label>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Advance to</th>
                <th scope="col">Academy</th>
                <th scope="col">Reason</th>
                <th scope="col" class="text-right">Amount</th>
                <th scope="col">Recovered</th>
                <th scope="col" class="text-right">Installments</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php $a = $about[$row->id] ?? []; $rec = $recovery[$row->id]; @endphp
                <tr wire:key="adv-{{ $row->id }}">
                    <td class="min-w-52">
                        <span class="font-medium text-ink">{{ ($a['name'] ?? '') !== '' ? $a['name'] : '—' }}</span>
                        <div class="text-xs text-ink-subtle">{{ ucfirst((string) $row->advance_to) }} · {{ $row->advance_to === 'staff' ? ($a['role'] ?? '') : ($row->advance_to === 'vendor' ? ($a['vehicle'] ?? 'NA') : 'own-vehicle bills') }}</div>
                        <div class="mt-0.5">@include('livewire.installments.partials.approval', ['approve' => $row->approve])</div>
                    </td>
                    <td>{{ ($a['academy'] ?? '') !== '' ? $a['academy'] : '—' }}</td>
                    <td>{{ ($a['reason'] ?? '') !== '' ? $a['reason'] : '—' }}</td>
                    <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ number_format((float) $row->advance_amount, 2) }}</td>
                    <td class="min-w-36">
                        @if ($rec['tracked'])
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-surface-muted ring-1 ring-line" aria-hidden="true">
                                <div class="h-full rounded-full bg-gold-500" style="width: {{ $rec['percent'] }}%"></div>
                            </div>
                            <div class="mt-1 text-xs tabular-nums text-ink-muted">{{ number_format($rec['recovered'], 2) }} · {{ $rec['percent'] }}%</div>
                        @else
                            <span class="text-xs text-ink-subtle">Not tracked (Staff Deductions)</span>
                        @endif
                    </td>
                    <td class="text-right tabular-nums">{{ $row->advance_to === 'agency' ? '—' : $row->no_of_installments }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <div class="flex justify-end gap-1">
                            <x-ui.button size="sm" variant="secondary" :href="route('installments.show', $row->id)">View</x-ui.button>
                            @if ($canEdit && \App\Services\Installments\Advances::editable($row))
                                <x-ui.button size="sm" variant="secondary" :href="route('installments.edit', $row->id)">Edit</x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="receipt" title="No advances found">{{ $recovered ? 'Fully recovered advances appear here.' : 'Advances you add appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
