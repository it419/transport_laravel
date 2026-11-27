@php use App\Queries\Vendor\VendorQuery; @endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Vendor Management' => route('managements.show', '7'), 'Vendors' => null]"
                      title="Vendors"
                      description="Contractors whose vehicles run the routes, in your academies, newest first.">
        @if ($canSeeDiscontinued)
            <x-ui.button variant="secondary" :href="route('vendor.discontinued')">Discontinued</x-ui.button>
        @endif
        @if ($canExport)
            <x-ui.button variant="secondary" icon="arrow-up-right" :href="$csv">Export CSV</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="user" :href="route('vendor.create')">Add vendor</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-52" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-44" wire:model.live="assigned" placeholder="Assigned or not" :options="['1' => 'Assigned', '0' => 'Not assigned']" aria-label="Vehicles assigned" />
            <x-ui.select class="w-full sm:w-44" wire:model.live="approval" placeholder="Approved or not" :options="['1' => 'Approved', '0' => 'Not approved']" aria-label="Approval" />
            <x-ui.input class="w-full sm:w-56" type="search" wire:model.live.debounce.400ms="keyword" placeholder="Name, code, mobile, PAN…" aria-label="Search vendors" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Vendor</th>
                <th scope="col">Academy</th>
                <th scope="col">Code</th>
                <th scope="col">PAN / GST</th>
                <th scope="col">Mobile</th>
                <th scope="col">Vehicles</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php $count = count(VendorQuery::vehicleIds($row->assigned_vehicle)); @endphp
                <tr wire:key="vendor-{{ $row->vendor_id }}">
                    <td class="min-w-52">
                        <span class="font-medium text-ink">{{ $row->vendor_name }}</span>
                        <div class="mt-0.5">
                            @if ((int) $row->vendor_approval_status === 1)
                                <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                            @else
                                <x-ui.badge tone="warning" dot>Not Approved</x-ui.badge>
                            @endif
                        </div>
                    </td>
                    <td>
                        {{ $names['academies'][(int) $row->academy_id] ?? 'NA' }}
                        <div class="text-xs text-ink-subtle">{{ $names['zones'][(int) $row->zone_id] ?? 'NA' }}</div>
                    </td>
                    <td class="whitespace-nowrap tabular-nums">{{ $row->vendor_code }}</td>
                    <td class="whitespace-nowrap tabular-nums">
                        {{ $row->pan_no }}
                        @if ((int) $row->pan_verify === 1)
                            <x-ui.icon name="check-circle" class="inline h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" title="PAN verified" />
                        @endif
                        <div class="text-xs text-ink-subtle">{{ $row->gst_no }}</div>
                    </td>
                    <td class="whitespace-nowrap tabular-nums">{{ $row->mobile_no }}</td>
                    <td class="whitespace-nowrap">
                        @if ($count > 0)
                            <x-ui.badge tone="primary">{{ $count }} {{ \Illuminate\Support\Str::plural('vehicle', $count) }}</x-ui.badge>
                        @else
                            <span class="text-ink-subtle">Not assigned</span>
                        @endif
                    </td>
                    <td class="w-px whitespace-nowrap text-right">
                        <div class="flex justify-end gap-1">
                            @if ($canView)
                                <x-ui.button size="sm" variant="secondary" :href="route('vendor.show', $row->vendor_id)">View</x-ui.button>
                            @endif
                            @if ($canEdit)
                                <x-ui.button size="sm" variant="secondary" :href="route('vendor.edit', $row->vendor_id)">Edit</x-ui.button>
                            @endif
                            @if ($canAssign && (int) $row->vendor_approval_status === 1)
                                <x-ui.button size="sm" variant="secondary" icon="bus" :href="route('vendor.vehicles', $row->vendor_id)">Vehicles</x-ui.button>
                            @endif
                            @if ($canDiscontinue)
                                <x-ui.button size="sm" variant="danger-outline" wire:click="confirmDiscontinue({{ $row->vendor_id }})">Discontinue</x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="user" title="No vendors found">{{ $filtered ? 'Try another academy, filter or search.' : 'Vendors you add appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDiscontinue)
        <x-ui.modal name="vendor-discontinue" title="Discontinue this vendor?" :description="$pending ? $pending->vendor_name.' ('.$pending->vendor_code.')' : null">
            <div class="grid gap-4">
                <p class="text-sm text-ink-muted">It leaves this list for the discontinued list and needs approving again if it is continued.
                    @if ($pendingVehicles > 0)
                        Its {{ $pendingVehicles }} {{ \Illuminate\Support\Str::plural('vehicle', $pendingVehicles) }} stay assigned to it, as in the old system.
                    @endif
                </p>
                <x-ui.field label="Remarks" for="remarks" name="remarks">
                    <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="3" maxlength="111" />
                </x-ui.field>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'vendor-discontinue')">Cancel</x-ui.button>
                <x-ui.button variant="danger" wire:click="discontinue" wire:loading.attr="disabled" wire:target="discontinue">Discontinue</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
