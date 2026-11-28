<div class="space-y-5">
    <x-ui.page-header banner icon="user"
                      :breadcrumbs="['People' => null, 'Conductor Management' => route('managements.show', '2'), 'Conductors' => route('conductor.index'), ($conductorId ? 'Edit' : 'Add') => null]"
                      :title="$conductorId ? 'Edit conductor' : 'Add conductor'"
                      description="A contract conductor of one of your academies, with his papers. He waits for approval before he can be put on a vehicle." />

    @if ($saved['approved'] ?? false)
        <x-ui.alert tone="warning">This conductor is approved. Saving a change sends him back for approval, and the change is recorded.</x-ui.alert>
    @endif

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Zone" for="zoneId" name="zoneId" required>
                        <x-ui.select id="zoneId" name="zoneId" wire:model.live="zoneId" placeholder="Select zone" :options="$zones" />
                    </x-ui.field>
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" :placeholder="$zoneId ? 'Select academy' : 'Choose the zone first'" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Aadhaar number" for="aadhaar" name="aadhaar" required>
                        <x-ui.input id="aadhaar" name="aadhaar" wire:model="aadhaar" inputmode="numeric" maxlength="12" autocomplete="off" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Name" for="name" name="name" required>
                        <x-ui.input id="name" name="name" wire:model="name" maxlength="100" />
                    </x-ui.field>
                    <x-ui.field label="Father's name" for="fatherName" name="fatherName" required>
                        <x-ui.input id="fatherName" name="fatherName" wire:model="fatherName" maxlength="100" />
                    </x-ui.field>
                    <div class="grid grid-cols-2 gap-4">
                        <x-ui.field label="Age" for="age" name="age" required>
                            <x-ui.input id="age" name="age" wire:model="age" inputmode="numeric" maxlength="2" />
                        </x-ui.field>
                        <x-ui.field label="Gender" for="gender" name="gender" required>
                            <x-ui.select id="gender" name="gender" wire:model="gender" placeholder="Select" :options="$genders" />
                        </x-ui.field>
                    </div>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Mobile number" for="mobile" name="mobile" required>
                        <x-ui.input id="mobile" name="mobile" wire:model="mobile" inputmode="numeric" maxlength="10" />
                    </x-ui.field>
                    <x-ui.field label="Address" for="address" name="address" class="lg:col-span-2">
                        <x-ui.input id="address" name="address" wire:model="address" maxlength="500" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    @foreach ($docs as $column => [$label, , $imageOnly])
                        @php($hasOne = isset($saved['documents'][$column]))
                        <x-ui.field :label="$label" :for="'doc-'.$column" :name="'documents.'.$column" :required="! $conductorId && in_array($column, \App\Livewire\Conductor\ConductorForm::REQUIRED_ON_ADD, true)">
                            <x-ui.file-drop :id="'doc-'.$column" :model="'documents.'.$column" :accept="$column === 'conductor_adhaar_document' ? '.pdf' : ($imageOnly ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png')"
                                            :current="$hasOne ? $saved['documents'][$column] : null"
                                            :hint="($hasOne ? 'Replaces the current file. ' : '').($column === 'conductor_adhaar_document' ? 'PDF only.' : ($imageOnly ? 'JPG or PNG.' : 'PDF, JPG or PNG.'))" />
                        </x-ui.field>
                    @endforeach
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$conductorId ? route('conductor.show', $conductorId) : route('conductor.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,documents">{{ $conductorId ? 'Save changes' : 'Add conductor' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Checked before saving" icon="shield-check">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>The Aadhaar number has 12 digits and belongs to no other conductor (deleted ones aside).</li>
                    <li>The mobile number has 10 digits.</li>
                    <li>The Aadhaar is uploaded as a PDF; the photo as a JPG or PNG.</li>
                    <li>Only your academies can be chosen.</li>
                    @if ($conductorId)<li>An older record whose number does not fit can be saved unchanged; a new number must fit.</li>@endif
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
