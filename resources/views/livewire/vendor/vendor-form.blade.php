<div class="space-y-5">
    <x-ui.page-header banner icon="user"
                      :breadcrumbs="['Billing' => null, 'Vendor Management' => route('managements.show', '7'), 'Vendors' => route('vendor.index'), ($vendorId ? 'Edit' : 'Add') => null]"
                      :title="$vendorId ? 'Edit vendor' : 'Add vendor'"
                      :description="$vendorId ? 'Changes keep the vendor code and who added the vendor.' : 'A new vendor waits for approval before vehicles can be given to it.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="PAN" for="pan" name="pan" required class="lg:col-span-1">
                        <div class="flex gap-2">
                            <x-ui.input id="pan" name="pan" wire:model.live.debounce.400ms="pan" maxlength="10" class="uppercase" />
                            <x-ui.button type="button" variant="secondary" wire:click="checkPan" wire:loading.attr="disabled" wire:target="checkPan">Check PAN</x-ui.button>
                        </div>
                        @if ($panCheck)
                            <x-ui.alert :tone="$panCheck->verified ? 'success' : 'warning'" class="mt-2">{{ $panCheck->message }}</x-ui.alert>
                        @elseif ($checkNotice !== '')
                            <x-ui.alert tone="warning" class="mt-2">{{ $checkNotice }}{{ $storedVerified ? ' The earlier verification stays.' : '' }}</x-ui.alert>
                        @elseif ($storedVerified)
                            <p class="mt-1 text-xs text-emerald-700 dark:text-emerald-300">Verified earlier.</p>
                        @endif
                    </x-ui.field>
                    <x-ui.field label="Name of party" for="name" name="name" required class="lg:col-span-2" hint="A verified PAN fills in the name on the PAN.">
                        <x-ui.input id="name" name="name" wire:model="name" maxlength="100" />
                    </x-ui.field>
                </div>

                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" placeholder="Select academy" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Mobile number" for="mobile" name="mobile" required hint="10 digits; vehicle messages go here on WhatsApp.">
                        <x-ui.input id="mobile" name="mobile" wire:model="mobile" inputmode="numeric" maxlength="10" />
                    </x-ui.field>
                    <x-ui.field label="GST number" for="gst" name="gst" required>
                        <x-ui.input id="gst" name="gst" wire:model="gst" maxlength="100" />
                    </x-ui.field>
                </div>

                <x-ui.field label="Address" for="address" name="address" required>
                    <x-ui.textarea id="address" name="address" wire:model="address" rows="2" maxlength="225" />
                </x-ui.field>

                <fieldset class="grid gap-4 rounded-md border border-line p-4 lg:grid-cols-2">
                    <legend class="px-1 text-sm font-semibold text-ink">Bank account</legend>
                    <x-ui.field label="Bank" for="bank" name="bank" required>
                        <x-ui.select id="bank" name="bank" wire:model="bank" placeholder="Select bank" :options="$banks" />
                    </x-ui.field>
                    <x-ui.field label="Branch name" for="branch" name="branch" required>
                        <x-ui.input id="branch" name="branch" wire:model="branch" maxlength="255" />
                    </x-ui.field>
                    <x-ui.field label="Account number" for="account" name="account" required>
                        <x-ui.input id="account" name="account" wire:model="account" maxlength="100" inputmode="numeric" />
                    </x-ui.field>
                    <x-ui.field label="IFSC code" for="ifsc" name="ifsc" required hint="Such as SBIN0001234.">
                        <x-ui.input id="ifsc" name="ifsc" wire:model="ifsc" maxlength="11" class="uppercase" />
                    </x-ui.field>
                </fieldset>

                <fieldset class="grid gap-4 rounded-md border border-line p-4 lg:grid-cols-2">
                    <legend class="px-1 text-sm font-semibold text-ink">Documents</legend>
                    @foreach (['accountDocument' => ['Account document (cheque or passbook)', 'account_document', true], 'panDocument' => ['PAN document', 'pan_document', true], 'aadharDocument' => ['Aadhaar document', 'aadhar_document', false], 'otherDocument' => ['Other documents', 'anyother_document', false]] as $model => [$label, $column, $required])
                        <x-ui.field :label="$label" :for="$model" :name="$model" :required="$required && ! $vendorId">
                            <x-ui.file-drop :id="$model" :model="$model" accept=".pdf,.jpg,.jpeg,.png" :current="($original[$column] ?? '') !== '' ? $original[$column] : null"
                                            :hint="($vendorId && ($original[$column] ?? '') !== '' ? 'Optional: replaces the current file. ' : '').'PDF or JPG, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                        </x-ui.field>
                    @endforeach
                </fieldset>

                <div class="grid gap-4 lg:grid-cols-2">
                    @foreach ([['relativeWorking', 'relativeWho', 'Any relative working in Kalgidhar Trust?', 'Who, and where'], ['childStudying', 'childWho', 'Any relative/child studying in Akal Academy?', 'Who, and which academy']] as [$answer, $who, $question, $whoLabel])
                        <fieldset class="rounded-md border border-line p-4">
                            <legend class="px-1 text-sm font-semibold text-ink">{{ $question }}</legend>
                            <div class="flex gap-6 text-sm">
                                @foreach (['Yes', 'No'] as $option)
                                    <label class="inline-flex items-center gap-2">
                                        <input type="radio" name="{{ $answer }}" value="{{ $option }}" wire:model.live="{{ $answer }}" class="border-line-strong text-primary-600 focus:ring-primary-500"> {{ $option }}
                                    </label>
                                @endforeach
                            </div>
                            @if ($this->{$answer} === 'Yes')
                                <x-ui.field :label="$whoLabel" :for="$who" :name="$who" required class="mt-3">
                                    <x-ui.input :id="$who" :name="$who" wire:model="{{ $who }}" maxlength="100" />
                                </x-ui.field>
                            @endif
                        </fieldset>
                    @endforeach
                </div>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('vendor.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,accountDocument,panDocument,aadharDocument,otherDocument">{{ $vendorId ? 'Save changes' : 'Save vendor' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="PAN check" icon="shield-check">
                <p class="text-sm text-ink-muted">
                    @if ($surePassReady)
                        "Check PAN" asks SurePass whether the PAN is real and linked with Aadhaar; only then is the vendor marked verified, with the name on the PAN. Each check is paid, so use it once the PAN is typed in full. Saving works without it.
                    @else
                        The PAN check is not set up on this server (an administrator runs <code>php artisan legacy:surepass-key --from-legacy</code>). Saving works without it.
                    @endif
                </p>
            </x-ui.card>
            <x-ui.card title="Checked on saving" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>No other vendor may have the same PAN.</li>
                    <li>PAN, mobile and IFSC must have their usual form; on an older vendor, values left as they were are not re-checked.</li>
                    <li>The vendor code (KL…) is given once and never changes.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
