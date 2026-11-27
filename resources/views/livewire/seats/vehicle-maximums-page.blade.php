<div class="space-y-5">
    <x-ui.page-header banner icon="package"
                      :breadcrumbs="['Fleet' => null, 'Seat Control' => route('managements.show', '31'), 'Vehicle seat limits' => route('seats.vehicle.index'), 'Per vehicle' => null]"
                      title="Drivers and conductors per vehicle"
                      description="The most drivers and conductors a vehicle may have; 4 each until set." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model.live="academyId" placeholder="Select academy" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required>
                        <x-ui.select id="vehicleId" name="vehicleId" wire:model.live="vehicleId" :placeholder="$academyId ? ($vehicles === [] ? 'No active vehicle' : 'Select vehicle') : 'Choose the academy first'" :options="$vehicles" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Most drivers" for="drivers" name="drivers" required>
                        <x-ui.input id="drivers" name="drivers" wire:model="drivers" inputmode="numeric" :disabled="! $vehicleId" />
                    </x-ui.field>
                    <x-ui.field label="Most conductors" for="conductors" name="conductors" required>
                        <x-ui.input id="conductors" name="conductors" wire:model="conductors" inputmode="numeric" :disabled="! $vehicleId" />
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('seats.vehicle.index')">Back</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">Save</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="About these numbers" icon="info">
                <p class="text-sm text-ink-muted">They are kept with the vehicle as in the old system. Nothing in the system stops a vehicle going over them today.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
