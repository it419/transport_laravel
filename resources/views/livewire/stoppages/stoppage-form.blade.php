<div class="space-y-5">
    <x-ui.page-header banner icon="map-pin"
                      :breadcrumbs="['Routes' => null, 'Route Management' => route('managements.show', '24'), 'Stoppages' => route('stoppages.index'), ($stoppageId ? 'Edit' : 'Add') => null]"
                      :title="$stoppageId ? 'Edit stoppage' : 'Add stoppage'"
                      description="A stop of one of your academies: its village, its place on the map and its road distance from the academy." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model.live="academyId" placeholder="Select academy" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Stoppage name" for="name" name="name" required class="lg:col-span-2">
                        <x-ui.input id="name" name="name" wire:model="name" maxlength="255" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.field label="State" for="stateId" name="stateId" required>
                        <x-ui.select id="stateId" name="stateId" wire:model.live="stateId" placeholder="Select state" :options="$states" />
                    </x-ui.field>
                    <x-ui.field label="District" for="districtId" name="districtId" required>
                        <x-ui.select id="districtId" name="districtId" wire:model.live="districtId" :placeholder="$stateId ? 'Select district' : 'Choose the state first'" :options="$districts" />
                    </x-ui.field>
                    <x-ui.field label="Block" for="blockId" name="blockId" required>
                        <x-ui.select id="blockId" name="blockId" wire:model.live="blockId" :placeholder="$districtId ? 'Select block' : 'Choose the district first'" :options="$blocks" />
                    </x-ui.field>
                    <x-ui.field label="Village" for="villageId" name="villageId" required>
                        <x-ui.select id="villageId" name="villageId" wire:model="villageId" :placeholder="$blockId ? 'Select village' : 'Choose the block first'" :options="$villages" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
                    <x-ui.field label="Latitude" for="latitude" name="latitude" required>
                        <x-ui.input id="latitude" name="latitude" wire:model.live.debounce.500ms="latitude" inputmode="decimal" maxlength="20" />
                    </x-ui.field>
                    <x-ui.field label="Longitude" for="longitude" name="longitude" required>
                        <x-ui.input id="longitude" name="longitude" wire:model.live.debounce.500ms="longitude" inputmode="decimal" maxlength="20" />
                    </x-ui.field>
                    <x-ui.field label="Distance from academy (km)" for="distance" name="distance">
                        <x-ui.input id="distance" name="distance" wire:model="distance" inputmode="decimal" maxlength="10" />
                    </x-ui.field>
                    <x-ui.button type="button" variant="secondary" icon="route" wire:click="calculate" wire:loading.attr="disabled" wire:target="calculate">Calculate</x-ui.button>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('stoppages.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,calculate">{{ $stoppageId ? 'Save changes' : 'Add stoppage' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="On the map" icon="map">
                @if ($hasPoint)
                    <x-ui.google-map :data="$map" label="The stoppage and its academy" height="h-64" :zoom="12" />
                    <p class="mt-2 text-xs text-ink-subtle">The academy (A) and the stoppage. Check the point before saving.</p>
                @else
                    <p class="text-sm text-ink-muted">Type the latitude and longitude to see the point here.</p>
                @endif
            </x-ui.card>
            <x-ui.card title="Checked before saving" icon="shield-check">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>The academy has no other stoppage of this name in this village.</li>
                    <li>The latitude is between -90 and 90, the longitude between -180 and 180.</li>
                    <li>"Calculate" asks Google for the road distance from the academy; you can also type it.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
