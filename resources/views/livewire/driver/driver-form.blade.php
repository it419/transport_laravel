@php($adding = $driverId === null)
<div class="space-y-5">
    <x-ui.page-header banner icon="user"
                      :breadcrumbs="['People' => null, 'Driver Management' => route('managements.show', '1'), 'Drivers' => route('driver.index'), ($adding ? 'Add' : 'Edit') => null]"
                      :title="$adding ? 'Add driver' : 'Edit '.($saved['name'] ?: 'driver')"
                      :description="$adding ? 'Look the licence up first: the driver\'s details come from the licence record. He waits for approval before he can be put on a vehicle.' : 'Zone, academy, transport licence validity, mobile, Aadhaar and papers. The licence details come from the licence record (Fetch on his page).'" />

    @if ($saved['approved'] ?? false)
        <x-ui.alert tone="warning">This driver is approved. Saving a change sends him back for approval, and the change is recorded.</x-ui.alert>
    @endif

    <x-ui.with-aside>
        <form wire:submit="save" class="grid gap-5">
            <x-ui.card title="Driving licence" icon="shield-check">
                @if ($adding)
                    <div class="grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                        <x-ui.field label="Licence number" for="licence" name="licence" required>
                            <x-ui.input id="licence" name="licence" wire:model.blur="licence" maxlength="30" autocomplete="off" />
                        </x-ui.field>
                        <x-ui.field label="Date of birth" for="dob" name="dob" required>
                            <x-ui.input id="dob" name="dob" type="date" wire:model.blur="dob" />
                        </x-ui.field>
                        <x-ui.button type="button" variant="secondary" icon="search" wire:click="lookUp" wire:loading.attr="disabled" wire:target="lookUp">Look up</x-ui.button>
                    </div>
                    <p wire:loading wire:target="lookUp" class="mt-3 text-xs text-ink-subtle">Asking the licence service…</p>
                @endif
                @if ($found !== [])
                    <div class="mt-4 rounded-md border border-line bg-surface-muted p-4">
                        <p class="mb-3 flex items-center gap-2 text-sm font-medium text-ink"><x-ui.badge tone="success" dot>Found</x-ui.badge> {{ $found['name'] }}</p>
                        <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                            @foreach (['Licence' => $found['license_number'], "Father's / husband's name" => $found['father_or_husband_name'], 'Date of birth' => $found['dob'],
                                'Gender' => $found['gender'], 'Transport validity' => $found['transport_doe'], 'Licence validity' => $found['doe'],
                                'Vehicle classes' => $found['vehicle_classes'], 'State' => $found['state'], 'Address' => $found['permanent_address']] as $label => $value)
                                <div><dt class="text-ink-subtle">{{ $label }}</dt><dd class="text-ink">{{ $value !== '' ? $value : '—' }}</dd></div>
                            @endforeach
                        </dl>
                    </div>
                @elseif (! $adding)
                    <dl class="grid gap-3 text-sm sm:grid-cols-3">
                        <div><dt class="text-ink-subtle">Licence</dt><dd class="text-ink">{{ $licence ?: '—' }}</dd></div>
                        <div><dt class="text-ink-subtle">Date of birth</dt><dd class="text-ink">{{ $dob ?: '—' }}</dd></div>
                        <div><dt class="text-ink-subtle">Name</dt><dd class="text-ink">{{ $saved['name'] ?: '—' }}</dd></div>
                    </dl>
                @endif
            </x-ui.card>

            <x-ui.card title="Academy and contact" icon="building">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Zone" for="zoneId" name="zoneId" required>
                        <x-ui.select id="zoneId" name="zoneId" wire:model.live="zoneId" placeholder="Select zone" :options="$zones" />
                    </x-ui.field>
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" :placeholder="$zoneId ? 'Select academy' : 'Choose the zone first'" :options="$academies" />
                    </x-ui.field>
                    @unless ($adding)
                        <x-ui.field label="Transport licence valid to" for="transportDoe" name="transportDoe" required>
                            <x-ui.input id="transportDoe" name="transportDoe" type="date" wire:model="transportDoe" />
                        </x-ui.field>
                    @endunless
                    <x-ui.field label="Mobile number" for="mobile" name="mobile" required>
                        <x-ui.input id="mobile" name="mobile" wire:model="mobile" inputmode="numeric" maxlength="10" />
                    </x-ui.field>
                    <x-ui.field label="Aadhaar number" for="aadhaar" name="aadhaar" required>
                        <x-ui.input id="aadhaar" name="aadhaar" wire:model="aadhaar" inputmode="numeric" maxlength="12" autocomplete="off" />
                    </x-ui.field>
                </div>
            </x-ui.card>

            <x-ui.card title="Papers" icon="file-text">
                <div class="grid gap-4 lg:grid-cols-3">
                    @foreach ($docs as $column => [$label, , $imageOnly])
                        @php($hasOne = isset($saved['documents'][$column]))
                        @php($pdfOnly = in_array($column, \App\Livewire\Driver\DriverForm::PDF_ONLY, true))
                        <x-ui.field :label="$label" :for="'doc-'.$column" :name="'documents.'.$column" :required="$adding && in_array($column, \App\Livewire\Driver\DriverForm::REQUIRED_ON_ADD, true)">
                            <x-ui.file-drop :id="'doc-'.$column" :model="'documents.'.$column" :accept="$pdfOnly ? '.pdf' : ($imageOnly ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png')"
                                            :current="$hasOne ? $saved['documents'][$column] : null"
                                            :hint="($hasOne ? 'Replaces the current file. ' : '').($pdfOnly ? 'PDF only.' : ($imageOnly ? 'JPG or PNG.' : 'PDF, JPG or PNG.'))" />
                        </x-ui.field>
                    @endforeach
                </div>
            </x-ui.card>

            <div class="flex justify-end gap-2">
                <x-ui.button variant="secondary" :href="$adding ? route('driver.index') : route('driver.show', $driverId)">Cancel</x-ui.button>
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,documents,lookUp">{{ $adding ? 'Add driver' : 'Save changes' }}</x-ui.button>
            </div>
        </form>
        <x-slot:aside>
            <x-ui.card title="Checked before saving" icon="shield-check">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    @if ($adding)
                        <li>The licence is looked up with the date of birth; the name, father's name, address, validity and classes are saved as the licence record gives them.</li>
                        <li>One licence number belongs to one driver (deleted ones aside).</li>
                        <li>Each lookup is paid: {{ $lookupLimit }} per person per hour.</li>
                    @endif
                    <li>The mobile number has 10 digits, the Aadhaar number 12.</li>
                    <li>The licence and Aadhaar are uploaded as PDFs; the photo as a JPG or PNG.</li>
                    <li>Only your academies can be chosen.</li>
                    @unless ($adding)<li>An older record whose number does not fit can be saved unchanged; a new number must fit.</li>@endunless
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
