<div class="space-y-5">
    <x-ui.page-header banner icon="bus"
                      :breadcrumbs="['Routes' => null, 'Route Management' => route('managements.show', '24'), 'Routes' => route('stoppages.assigned'), 'Assign' => null]"
                      title="Assign a stoppage to a vehicle"
                      description="Choose the academy and its vehicle, then find the stop by name. A new stop starts at the top of the route, as in the old system; reorder it on the route page." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model.live="academyId" placeholder="Select academy" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required>
                        <x-ui.select id="vehicleId" name="vehicleId" wire:model="vehicleId" :placeholder="$academyId ? 'Select vehicle' : 'Choose the academy first'" :options="$vehicles" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Find the stoppage" for="search" name="search">
                        <x-ui.input id="search" name="search" icon="search" type="search" wire:model.live.debounce.300ms="search" placeholder="Type part of the name…" autocomplete="off" />
                    </x-ui.field>
                    <x-ui.field label="Stoppage" for="stoppageId" name="stoppageId" required>
                        <x-ui.select id="stoppageId" name="stoppageId" wire:model="stoppageId" :placeholder="$found === [] ? 'Type a name to find stops' : 'Select stoppage'" :options="$found" />
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('stoppages.assigned')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">Assign</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="How it works" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>Vehicles offered: active, approved and not on hold, of the academy chosen.</li>
                    <li>Stops offered: those of your academies that are switched on (up to {{ \App\Queries\Stoppages\StoppageQuery::SEARCH_LIMIT }} at a time; type more of the name to narrow).</li>
                    <li>A stop already on the vehicle is refused; one taken off before is put back and logged.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
