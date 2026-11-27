@php($Q = \App\Queries\Battery\BatteryQuery::class)
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), 'Batteries' => null]" title="Batteries"
                      description="The active battery of each vehicle of your academies: one per vehicle; a battery is replaced with Change battery, which keeps the old one in its history.">
        <x-ui.button variant="secondary" icon="clipboard" :href="route('battery.changes')">Changes</x-ui.button>
        <x-ui.button variant="secondary" icon="calendar-check" :href="route('battery.old')">Old batteries</x-ui.button>
        @if ($isAdmin)
            <x-ui.button variant="secondary" icon="shield-check" :href="route('battery.verification')">Verification</x-ui.button>
        @endif
        <x-ui.button variant="secondary" icon="file-text" :href="route('battery.print', $exportQuery)" target="_blank">Print</x-ui.button>
        @if ($canCsv)
            <x-ui.button variant="secondary" icon="file-text" :href="route('battery.export', $exportQuery)">CSV</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="zap" :href="route('battery.create')">Add battery</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Serial or odometer…" wire:model.live.debounce.300ms="search" aria-label="Search serial number or odometer" /></div>
            @if (count($academies) > 1)
                <x-ui.select class="w-full sm:w-48" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            @endif
            <x-ui.select class="w-full sm:w-44" wire:model.live="vehicle" placeholder="Every vehicle" :options="$vehicles" aria-label="Vehicle" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="model" placeholder="Every model" :options="$models" aria-label="Battery model" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="make" placeholder="Every make" :options="$makes" aria-label="Battery make" />
            <label class="inline-flex items-center gap-2 text-sm text-ink-muted">
                <input type="checkbox" wire:model.live="doubles" class="rounded border-line-strong text-primary-700 focus:ring-primary-500">
                Two or more on a vehicle
            </label>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Vehicle</th>
                <th scope="col">Academy</th>
                <th scope="col">Model · make</th>
                <th scope="col">Serial number</th>
                <th scope="col" class="text-right">Odometer</th>
                <th scope="col">Purchased</th>
                <th scope="col">Approval</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $b)
                @php($approved = (int) $b->battery_approval_status === 1)
                <tr wire:key="battery-{{ $b->battery_id }}">
                    <td class="font-medium">
                        <a href="{{ route('battery.show', $b->battery_id) }}" class="hover:underline">{{ $b->rc_number }}</a>
                        @if ((int) $b->active_on_vehicle > 1)
                            <span class="mt-1 block"><x-ui.badge tone="warning" icon="alert-triangle">{{ $b->active_on_vehicle }} active batteries</x-ui.badge></span>
                        @endif
                    </td>
                    <td class="text-ink-muted">{{ $b->academy ?? 'NA' }}</td>
                    <td>{{ $b->battery_model ?? 'NA' }} <span class="text-ink-subtle">· {{ $b->battery_make ?? 'NA' }}</span></td>
                    <td class="tabular-nums">{{ $b->battery_serial_number !== '' ? $b->battery_serial_number : 'NA' }}</td>
                    <td class="text-right tabular-nums text-ink-muted">{{ $b->odo_meter }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $b->purchase_date ?: '—' }}</td>
                    <td>
                        <x-ui.badge :tone="match ((int) $b->battery_approval_status) { 1 => 'success', 2 => 'danger', default => 'warning' }" dot>{{ $Q::approvalLabel($b->battery_approval_status) }}</x-ui.badge>
                    </td>
                    <td class="w-px whitespace-nowrap text-right">
                        <x-ui.dropdown>
                            <x-ui.dropdown-item icon="eye" :href="route('battery.show', $b->battery_id)">{{ $b->has_log ? 'Open with history' : 'Open' }}</x-ui.dropdown-item>
                            @if ($canEdit)
                                <x-ui.dropdown-item icon="zap" :href="route('battery.change', $b->battery_id)">Change battery</x-ui.dropdown-item>
                                @unless ($approved)
                                    <x-ui.dropdown-item icon="wrench" :href="route('battery.edit', $b->battery_id)">Edit</x-ui.dropdown-item>
                                @endunless
                            @endif
                            @if ($canApprove && ! $approved)
                                <x-ui.dropdown-item icon="check-circle" wire:click="confirmApproval({{ $b->battery_id }}, 1)">Approve</x-ui.dropdown-item>
                                @if ((int) $b->battery_approval_status !== 2)
                                    <x-ui.dropdown-item icon="x-circle" danger wire:click="confirmApproval({{ $b->battery_id }}, 2)">Unapprove</x-ui.dropdown-item>
                                @endif
                            @endif
                        </x-ui.dropdown>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="zap" title="No batteries found">{{ $academy || $vehicle || $model || $make || $doubles || trim($search) !== '' ? 'Try another search or filter.' : 'Batteries you add appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canApprove)
        @php($approving = $pendingStatus === 1)
        <x-ui.confirm name="battery-approval" :title="$approving ? 'Approve this battery?' : 'Unapprove this battery?'" :confirm="$approving ? 'Approve' : 'Unapprove'"
                      :tone="$approving ? 'primary' : 'danger'" wire:click="approve">
            @if ($pending)
                The battery <strong class="text-ink">{{ $pending->battery_serial_number }}</strong> of <strong class="text-ink">{{ $pending->rc_number }}</strong>
                {{ $approving ? 'is approved. An approved battery can no longer be edited; it is replaced with Change battery.' : 'is marked unapproved. It can still be edited and approved later.' }}
            @endif
        </x-ui.confirm>
    @endif
</div>
