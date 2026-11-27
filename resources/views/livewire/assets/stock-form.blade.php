<div class="space-y-5">
    <x-ui.page-header banner icon="package"
                      :breadcrumbs="['Office' => null, 'Asset Management' => route('managements.show', '9'), 'Stock' => route('assets.index'), ($stockId ? 'Edit' : 'Add') => null]"
                      :title="$stockId ? 'Edit stock' : 'Add stock'"
                      :description="$stockId ? 'Change where it is and what it cost; quantities change through Receive, Scrap or Shift once it has moved.' : 'An asset an academy holds, with its opening quantity. To add more of something it already has, use Receive.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" placeholder="Select academy" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Asset type" for="typeId" name="typeId" required>
                        <x-ui.select id="typeId" name="typeId" wire:model.live="typeId" placeholder="Select asset type" :options="$types" />
                    </x-ui.field>
                    <x-ui.field label="Asset" for="assetId" name="assetId" required>
                        <x-ui.select id="assetId" name="assetId" wire:model.live="assetId" :placeholder="$typeId ? 'Select asset' : 'Choose the type first'" :options="$assets" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Unit" for="unitId" name="unitId" hint="Filled from the asset.">
                        <x-ui.select id="unitId" name="unitId" wire:model="unitId" placeholder="Select unit" :options="$units" />
                    </x-ui.field>
                    <x-ui.field label="Quantity" for="quantity" name="quantity" required :hint="$moved ? 'Locked: this stock has moved; use Receive, Scrap or Shift on its page.' : null">
                        <x-ui.input id="quantity" name="quantity" wire:model="quantity" inputmode="decimal" :disabled="$moved" />
                    </x-ui.field>
                    <x-ui.field label="Cost" for="cost" name="cost" required>
                        <x-ui.input id="cost" name="cost" wire:model="cost" inputmode="decimal" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Room" for="room" name="room" class="lg:col-span-2">
                        <x-ui.input id="room" name="room" wire:model="room" maxlength="225" />
                    </x-ui.field>
                    <x-ui.field label="Date" for="date" name="date">
                        <x-ui.input id="date" name="date" type="date" wire:model="date" max="{{ now()->toDateString() }}" />
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$stockId ? route('assets.show', $stockId) : route('assets.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $stockId ? 'Save changes' : 'Add stock' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Checked on saving" icon="shield-check">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>One row per academy and asset, as in the old system: a second one is refused.</li>
                    <li>Only your academies can be chosen.</li>
                    <li>Quantities and cost are numbers, up to 2 decimals.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
