<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Conductor Management' => route('managements.show', '2'), 'Assign trust conductor' => null]"
                      title="Trust conductors"
                      description="Staff conductors on the trust vehicles of your academies: put one on a vehicle in working order, or take one off." />

    <x-ui.card title="Assign" icon="bus">
        <form wire:submit="save" class="grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <x-ui.field label="Staff conductor" for="staffId" name="staffId" required>
                <x-ui.select id="staffId" name="staffId" wire:model="staffId" placeholder="Select conductor" :options="$staff" />
            </x-ui.field>
            <x-ui.field label="Trust vehicle (In Working)" for="vehicleId" name="vehicleId" required>
                <x-ui.select id="vehicleId" name="vehicleId" wire:model="vehicleId" placeholder="Select vehicle" :options="$vehicles" />
            </x-ui.field>
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">Assign</x-ui.button>
        </form>
    </x-ui.card>

    <x-ui.table>
        <x-slot:toolbar><h2 class="text-sm font-semibold text-ink">On trust vehicles now</h2><span class="ml-auto text-xs text-ink-subtle">{{ count($assigned) }}</span></x-slot:toolbar>
        <thead><tr><th scope="col">Vehicle</th><th scope="col">Conductor</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
            @forelse ($assigned as $a)
                <tr wire:key="trust-{{ $a->vehicle_id }}">
                    <td class="font-medium">{{ $a->rc_number }}</td>
                    <td>{{ $a->name }}</td>
                    <td class="w-px whitespace-nowrap text-right"><x-ui.button size="sm" variant="danger-outline" wire:click="confirmUnassign({{ $a->vehicle_id }})">Take off</x-ui.button></td>
                </tr>
            @empty
                <tr><td colspan="3"><x-ui.empty-state icon="bus" title="No trust conductors assigned">Assigned staff conductors appear here.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    <x-ui.confirm name="trust-unassign" title="Take this conductor off?" confirm="Take off" wire:click="unassign">
        @if ($pending)<strong class="text-ink">{{ $pending->name }}</strong> is taken off {{ $pending->rc_number }}; the change is logged, as in the old system.@endif
    </x-ui.confirm>
</div>
