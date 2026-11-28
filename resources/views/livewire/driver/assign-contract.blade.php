<div class="space-y-5">
    <x-ui.page-header banner icon="bus"
                      :breadcrumbs="['People' => null, 'Driver Management' => route('managements.show', '1'), 'Assign contract driver' => null]"
                      title="Put a driver on a contract vehicle"
                      description="An approved driver of your academies who is on no vehicle. A vehicle that already has one gets the new driver in his place." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Driver" for="driverId" name="driverId" required>
                        <x-ui.select id="driverId" name="driverId" wire:model="driverId" placeholder="Select driver" :options="$drivers" />
                    </x-ui.field>
                    <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required>
                        <x-ui.select id="vehicleId" name="vehicleId" wire:model.live="vehicleId" placeholder="Select vehicle" :options="$vehicles" />
                    </x-ui.field>
                </div>
                @if ($chosen && $chosen['driver'])
                    <x-ui.alert tone="warning"><strong>{{ $chosen['driver'] }}</strong> is on {{ $chosen['rc'] }} now. Saving takes him off it (logged) and puts the chosen driver on.</x-ui.alert>
                @endif
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('driver.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $chosen && $chosen['driver'] ? 'Replace and assign' : 'Assign' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="How it works" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>{{ count($drivers) }} approved {{ count($drivers) === 1 ? 'driver is' : 'drivers are' }} on no vehicle.</li>
                    <li>A driver is on one vehicle at a time.</li>
                    <li>The academy principal gets a WhatsApp about the new driver (sent in the background; see the driver's page).</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
