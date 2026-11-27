@php($G = \App\Queries\Generators\GeneratorQuery::class)
<div class="space-y-5">
    <x-ui.page-header banner icon="package"
                      :breadcrumbs="['Billing' => null, 'Generator Management' => route('managements.show', '43'), 'Generators' => route('generators.index'), ($generatorId ? 'Edit' : 'Add') => null]"
                      :title="$generatorId ? 'Edit generator' : 'Add generator'"
                      description="Where the generator is, its make and rating, and its papers." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Zone" for="zoneId" name="zoneId" required>
                        <x-ui.select id="zoneId" name="zoneId" wire:model="zoneId" placeholder="Select zone" :options="$zones" />
                    </x-ui.field>
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" placeholder="Select academy" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Engine number" for="engineNo" name="engineNo" required>
                        <x-ui.input id="engineNo" name="engineNo" wire:model="engineNo" maxlength="100" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-4">
                    <x-ui.field label="Manufacturer" for="makerId" name="makerId" required>
                        <x-ui.select id="makerId" name="makerId" wire:model="makerId" placeholder="Select manufacturer" :options="$makers" />
                    </x-ui.field>
                    <x-ui.field label="kVA" for="kvaId" name="kvaId" required>
                        <x-ui.select id="kvaId" name="kvaId" wire:model="kvaId" placeholder="Select kVA" :options="$kvas" />
                    </x-ui.field>
                    <x-ui.field label="Type" for="generatorType" name="generatorType" required>
                        <x-ui.select id="generatorType" name="generatorType" wire:model="generatorType" placeholder="Select type" :options="$G::TYPES" />
                    </x-ui.field>
                    <x-ui.field label="Fuel" for="fuelType" name="fuelType" required>
                        <x-ui.select id="fuelType" name="fuelType" wire:model="fuelType" placeholder="Select fuel" :options="$G::FUELS" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-4">
                    <x-ui.field label="Cooling" for="coolingType" name="coolingType" required>
                        <x-ui.select id="coolingType" name="coolingType" wire:model="coolingType" placeholder="Select cooling" :options="$G::COOLING" />
                    </x-ui.field>
                    <x-ui.field label="Cylinders" for="cylinders" name="cylinders" required>
                        <x-ui.select id="cylinders" name="cylinders" wire:model="cylinders" placeholder="Select" :options="$G::CYLINDERS" />
                    </x-ui.field>
                    <x-ui.field label="Base" for="baseType" name="baseType" required>
                        <x-ui.select id="baseType" name="baseType" wire:model="baseType" placeholder="Select base" :options="$G::BASES" />
                    </x-ui.field>
                    <x-ui.field label="Average (litres an hour)" for="average" name="average" required>
                        <x-ui.input id="average" name="average" wire:model="average" inputmode="decimal" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Manufacturing date" for="manufacturingDate" name="manufacturingDate" required>
                        <x-ui.input id="manufacturingDate" name="manufacturingDate" type="date" wire:model="manufacturingDate" max="{{ now()->toDateString() }}" />
                    </x-ui.field>
                    <x-ui.field label="Purchase date" for="purchaseDate" name="purchaseDate" required>
                        <x-ui.input id="purchaseDate" name="purchaseDate" type="date" wire:model="purchaseDate" max="{{ now()->toDateString() }}" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    @foreach (['attachment' => ['Attachment', 'attachment'], 'anotherAttachment' => ['Another attachment', 'another_attachment'], 'picture' => ['Picture', 'picture']] as $property => [$label, $kind])
                        <x-ui.field :label="$label" :for="$property" :name="$property">
                            <x-ui.file-drop :id="$property" :model="$property" accept=".pdf,.jpg,.jpeg,.png" :current="$current[$kind] ?? null"
                                            :hint="(isset($current[$kind]) ? 'Replaces the current file. ' : '').'PDF, JPG or PNG.'" />
                        </x-ui.field>
                    @endforeach
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$generatorId ? route('generators.show', $generatorId) : route('generators.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,attachment,anotherAttachment,picture">{{ $generatorId ? 'Save changes' : 'Add generator' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Kept with the generator" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>Moving it to another zone or academy is logged, as in the old system.</li>
                    <li>A document stays until you upload a new one in its place.</li>
                    <li>Only your academies can be chosen.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
