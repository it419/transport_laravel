<div class="space-y-5">
    <x-ui.page-header banner icon="map-pin"
                      :breadcrumbs="['Routes' => null, 'Route Management' => route('managements.show', '24'), $k['plural'] => route('places.index', $kind), ($placeId ? 'Edit' : 'Add') => null]"
                      :title="($placeId ? 'Edit ' : 'Add ').strtolower($k['label'])"
                      :description="$k['parent'] ? 'A '.strtolower($k['label']).' in its '.strtolower(\App\Services\Stoppages\Places::kind($k['parent'])['label']).', with the code from the government list.' : 'A state, with its code from the government list.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                @if ($levels !== [])
                    <div class="grid gap-4 lg:grid-cols-3">
                        @if (in_array('state_id', $levels, true))
                            <x-ui.field label="State" for="stateId" name="stateId" required>
                                <x-ui.select id="stateId" name="stateId" wire:model.live="stateId" placeholder="Select state" :options="$states" />
                            </x-ui.field>
                        @endif
                        @if (in_array('district_id', $levels, true))
                            <x-ui.field label="District" for="districtId" name="districtId" required>
                                <x-ui.select id="districtId" name="districtId" wire:model.live="districtId" :placeholder="$stateId ? 'Select district' : 'Choose the state first'" :options="$districts" />
                            </x-ui.field>
                        @endif
                        @if (in_array('block_id', $levels, true))
                            <x-ui.field label="Block" for="blockId" name="blockId" required>
                                <x-ui.select id="blockId" name="blockId" wire:model="blockId" :placeholder="$districtId ? 'Select block' : 'Choose the district first'" :options="$blocks" />
                            </x-ui.field>
                        @endif
                    </div>
                @endif
                <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
                    <x-ui.field :label="$k['label'].' name'" for="name" name="name" required>
                        <x-ui.input id="name" name="name" wire:model="name" maxlength="255" />
                    </x-ui.field>
                    <x-ui.field label="Code" for="code" name="code" :required="(bool) $k['parent']">
                        <x-ui.input id="code" name="code" wire:model="code" maxlength="50" />
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('places.index', $kind)">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $placeId ? 'Save changes' : 'Add '.strtolower($k['label']) }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Checked before saving" icon="shield-check">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    @if ($k['parent'])
                        <li>The same name and code are not already in the chosen {{ strtolower(\App\Services\Stoppages\Places::kind($k['parent'])['label']) }}. Two places may share a name with different codes, as in the government list.</li>
                        <li>The {{ strtolower(\App\Services\Stoppages\Places::kind($k['parent'])['label']) }} belongs to the {{ $kind === 'district' ? 'state' : 'places' }} chosen above.</li>
                    @else
                        <li>No other state has this name.</li>
                    @endif
                    <li>Places are shared by every academy; switch one off instead of renaming it for another use.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
