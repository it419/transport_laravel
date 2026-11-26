<div class="space-y-5">
    <x-ui.page-header banner icon="fuel" :breadcrumbs="['Fuel & Billing' => null, 'Fuel Management' => route('managements.show', '51'), 'Fuel stations' => route('fuel.stations.index'), ($stationId ? 'Edit' : 'Add') => null]"
                      :title="$stationId ? 'Edit fuel station' : 'Add fuel station'"
                      description="A station of the society, its tank and the readings it started with." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Station name" for="station" name="station" required>
                        <x-ui.input id="station" name="station" wire:model="station" maxlength="111" />
                    </x-ui.field>
                    <x-ui.field label="Zone" for="zoneId" name="zoneId" required>
                        <x-ui.select id="zoneId" name="zoneId" wire:model="zoneId" placeholder="Select zone" :options="$zones" />
                    </x-ui.field>
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" placeholder="Select academy" :options="$academies" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-4">
                    <x-ui.field label="Tank capacity (L)" for="capacity" name="capacity" required>
                        <x-ui.input id="capacity" name="capacity" wire:model="capacity" inputmode="decimal" />
                    </x-ui.field>
                    <x-ui.field label="Opening balance (L)" for="openingBal" name="openingBal" required>
                        <x-ui.input id="openingBal" name="openingBal" wire:model="openingBal" inputmode="decimal" />
                    </x-ui.field>
                    <x-ui.field label="Opening pump meter" for="openingMeter" name="openingMeter" required>
                        <x-ui.input id="openingMeter" name="openingMeter" wire:model="openingMeter" inputmode="decimal" />
                    </x-ui.field>
                    <x-ui.field label="Contact mobile" for="contactNo" name="contactNo" required>
                        <x-ui.input id="contactNo" name="contactNo" wire:model="contactNo" inputmode="numeric" maxlength="10" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-2">
                    <x-ui.field label="Latitude" for="latitude" name="latitude" required>
                        <x-ui.input id="latitude" name="latitude" wire:model="latitude" inputmode="decimal" placeholder="30.71" />
                    </x-ui.field>
                    <x-ui.field label="Longitude" for="longitude" name="longitude" required>
                        <x-ui.input id="longitude" name="longitude" wire:model="longitude" inputmode="decimal" placeholder="77.31" />
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('fuel.stations.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $stationId ? 'Save changes' : 'Add station' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="About these readings" icon="info">
                <ul class="space-y-2 text-sm text-ink-muted">
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The opening balance is the fuel in the tank when the station started being recorded here.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The opening pump meter is the reading at that moment.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Each receipt then asks for the pump meter, which must not go back.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
