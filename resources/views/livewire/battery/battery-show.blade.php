@php($Q = \App\Queries\Battery\BatteryQuery::class)
@php($active = (int) $b->status === 1)
@php($approved = (int) $b->battery_approval_status === 1)
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), 'Batteries' => route('battery.index'), $b->rc_number => null]"
                      :title="'Battery of '.$b->rc_number"
                      :description="($b->academy ?? 'NA').' · '.($b->battery_model ?? 'NA').' · '.($b->battery_make ?? 'NA').' · serial '.($b->battery_serial_number ?: 'NA')">
        @if ($canEdit && $active)
            <x-ui.button icon="zap" :href="route('battery.change', $b->battery_id)">Change battery</x-ui.button>
            @unless ($approved)
                <x-ui.button variant="secondary" icon="wrench" :href="route('battery.edit', $b->battery_id)">Edit</x-ui.button>
            @endunless
        @endif
    </x-ui.page-header>

    @unless ($active)
        <x-ui.alert tone="warning">This battery is no longer active: it was taken off when its vehicle moved to another academy, or by the old system.</x-ui.alert>
    @endunless
    @if ($others->isNotEmpty())
        <x-ui.alert tone="warning">
            {{ $b->rc_number }} has {{ $others->count() + 1 }} active batteries; a vehicle should have one.
            The other{{ $others->count() > 1 ? 's' : '' }}:
            @foreach ($others as $o)<a href="{{ route('battery.show', $o->battery_id) }}" class="font-medium underline">{{ $o->battery_serial_number ?: 'no serial' }}</a>@if (! $loop->last), @endif @endforeach.
        </x-ui.alert>
    @endif

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card title="Fitted now" icon="zap">
                <div class="mb-4"><x-ui.badge :tone="match ((int) $b->battery_approval_status) { 1 => 'success', 2 => 'danger', default => 'warning' }" dot>{{ $Q::approvalLabel($b->battery_approval_status) }}</x-ui.badge></div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (['Model' => $b->battery_model ?? 'NA', 'Make' => $b->battery_make ?? 'NA', 'Serial number' => $b->battery_serial_number ?: 'NA',
                        'Odometer when fitted' => $b->odo_meter, 'Purchase date' => $b->purchase_date ?: 'Unknown',
                        'Added' => \Illuminate\Support\Carbon::parse($b->added_date)->format('d-m-Y H:i').(isset($staff[(int) $b->created_by]) ? ' · '.$staff[(int) $b->created_by] : '')] as $label => $value)
                        <div><dt class="text-ink-subtle">{{ $label }}</dt><dd class="tabular-nums text-ink">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if ($hasDocument)
                    <div class="mt-4"><x-ui.button size="sm" variant="secondary" icon="file-text" :href="route('battery.document', $b->battery_id)" target="_blank">Open the document</x-ui.button></div>
                @endif
            </x-ui.card>

            <x-ui.table>
                <x-slot:toolbar><h2 class="text-sm font-semibold text-ink">Earlier batteries</h2>
                    <span class="ml-auto text-xs text-ink-subtle">{{ $history->count() }} {{ $history->count() === 1 ? 'change' : 'changes' }}, newest first</span></x-slot:toolbar>
                <thead>
                    <tr>
                        <th scope="col">Changed</th>
                        <th scope="col">Model · make</th>
                        <th scope="col">Serial number</th>
                        <th scope="col" class="text-right">Odometer</th>
                        <th scope="col">Purchased</th>
                        <th scope="col">Reason</th>
                        <th scope="col"><span class="sr-only">Files</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($history as $l)
                        <tr wire:key="log-{{ $l->id }}">
                            <td class="whitespace-nowrap tabular-nums">{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('d-m-Y H:i') }}
                                @if (isset($staff[(int) $l->created_by]))<span class="block text-xs text-ink-subtle">{{ $staff[(int) $l->created_by] }}</span>@endif</td>
                            <td>{{ $l->battery_model ?? 'NA' }} <span class="text-ink-subtle">· {{ $l->battery_make ?? 'NA' }}</span></td>
                            <td class="tabular-nums">{{ $l->battery_serial_number ?: 'NA' }}</td>
                            <td class="text-right tabular-nums text-ink-muted">{{ $l->odo_meter }}</td>
                            <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $l->purchase_date ?: '—' }}</td>
                            <td class="text-ink-muted">{{ trim((string) $l->remarks) !== '' ? $l->remarks : '—' }}</td>
                            <td class="w-px whitespace-nowrap text-right">
                                <a href="{{ route('battery.voucher', $l->id) }}" target="_blank" class="text-sm font-medium text-primary-700 hover:underline dark:text-primary-300">Voucher</a>
                                @if ($logDocuments[$l->id] ?? false)
                                    <a href="{{ route('battery.log-document', $l->id) }}" target="_blank" class="ml-3 text-sm font-medium text-primary-700 hover:underline dark:text-primary-300">Document</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-ui.empty-state icon="clipboard" title="No changes yet">When this battery is changed, the one taken off is listed here.</x-ui.empty-state></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </div>
        <x-slot:aside>
            <x-ui.card title="Rules" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>{{ $needsReason ? 'This battery is less than 1.5 years old: changing it now needs a reason.' : 'This battery is 1.5 years old or more (or its purchase date is unknown): no reason is needed to change it.' }}</li>
                    <li>{{ $approved ? 'Approved: it can no longer be edited, only changed.' : 'Not approved yet: it can still be edited.' }}</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
