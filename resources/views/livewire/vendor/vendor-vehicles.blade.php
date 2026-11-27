<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Vendor Management' => route('managements.show', '7'), 'Vendors' => route('vendor.index'), $vendor->vendor_name => route('vendor.show', $vendor->vendor_id), 'Vehicles' => null]"
                      :title="'Vehicles of '.$vendor->vendor_name"
                      :description="'Code '.$vendor->vendor_code.'. A vehicle given here is told to the vendor on WhatsApp.'" />

    <x-ui.with-aside>
        <x-ui.table>
            <x-slot:toolbar>
                <h2 class="text-sm font-semibold text-ink">Assigned vehicles</h2>
                <span class="ml-auto text-xs text-ink-subtle">{{ count($assigned) }}</span>
            </x-slot:toolbar>
            <thead>
                <tr>
                    <th scope="col">RC number</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($assigned as $v)
                    <tr wire:key="av-{{ $v->vehicle_id }}">
                        <td class="font-medium tabular-nums text-ink">{{ $v->rc_number }}</td>
                        <td class="w-px whitespace-nowrap text-right">
                            @if ($canTakeOff)
                                <x-ui.button size="sm" variant="danger-outline" wire:click="confirmTakeOff({{ $v->vehicle_id }})">Take off</x-ui.button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="2"><x-ui.empty-state icon="bus" title="No vehicles yet">Vehicles given to this vendor appear here.</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>

        <x-slot:aside>
            <x-ui.card title="Give a vehicle" icon="bus">
                @if (! $approved)
                    <x-ui.alert tone="warning">This vendor must be approved before vehicles can be given to it, as in the old system.</x-ui.alert>
                @elseif ($free === [])
                    <p class="text-sm text-ink-muted">No free vehicle: every approved vendor vehicle already has a vendor.</p>
                @else
                    <form wire:submit="assign" class="grid gap-3">
                        <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required hint="Approved vendor vehicles that no other approved vendor has.">
                            <x-ui.select id="vehicleId" name="vehicleId" wire:model="vehicleId" placeholder="Select vehicle" :options="$free" />
                        </x-ui.field>
                        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="assign">Assign</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    @if ($canTakeOff)
        <x-ui.confirm name="vendor-take-off" title="Take this vehicle off?" confirm="Take off" tone="danger" wire:click="takeOff">
            <strong class="text-ink">{{ $pending }}</strong> is no longer this vendor's and can be given to another vendor.
        </x-ui.confirm>
    @endif
</div>
