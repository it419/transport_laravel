<div class="space-y-5">
    <x-ui.page-header banner icon="receipt"
                      :breadcrumbs="['Billing' => null, 'Installments Management' => route('managements.show', '37'), 'Advance payments' => route('installments.index'), ($advanceId ? 'Edit' : 'Add') => null]"
                      :title="$advanceId ? 'Edit advance' : 'Add advance'"
                      :description="$advanceId ? 'An advance can be changed until it is approved.' : 'The advance waits for approval; an email goes to the approvers and payments.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <x-ui.field label="Advance to" for="advanceTo" name="advanceTo" required>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Advance to">
                        @foreach ($types as $value => $label)
                            <label @class(['inline-flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm', 'border-gold-400 bg-gold-50 text-ink dark:bg-gold-400/10' => $advanceTo === $value, 'border-line text-ink-muted hover:bg-surface-muted' => $advanceTo !== $value])>
                                <input type="radio" name="advanceTo" value="{{ $value }}" wire:model.live="advanceTo" class="sr-only"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </x-ui.field>

                @if ($advanceTo === 'staff')
                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-ui.field label="Role" for="roleId" name="roleId" required>
                            <x-ui.select id="roleId" name="roleId" wire:model.live="roleId" placeholder="Select role" :options="$roles" />
                        </x-ui.field>
                        <x-ui.field label="Staff member" for="staffId" name="staffId" required>
                            <x-ui.select id="staffId" name="staffId" wire:model="staffId" :placeholder="$roleId ? 'Select staff member' : 'Choose the role first'" :options="$staff" />
                        </x-ui.field>
                    </div>
                @elseif ($advanceTo === 'vendor')
                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-ui.field label="Vendor" for="vendorId" name="vendorId" required>
                            <x-ui.select id="vendorId" name="vendorId" wire:model.live="vendorId" placeholder="Select vendor" :options="$vendors" />
                        </x-ui.field>
                        <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required hint="The vendor's assigned vehicles.">
                            <x-ui.select id="vehicleId" name="vehicleId" wire:model.live="vehicleId" :placeholder="$vendorId ? ($vehicles === [] ? 'This vendor has no vehicle' : 'Select vehicle') : 'Choose the vendor first'" :options="$vehicles" />
                        </x-ui.field>
                    </div>
                @elseif ($advanceTo === 'agency')
                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-ui.field label="Agency" for="agencyId" name="agencyId" required>
                            <x-ui.select id="agencyId" name="agencyId" wire:model="agencyId" placeholder="Select agency" :options="$agencies" />
                        </x-ui.field>
                        <x-ui.field label="Academy" for="academyId" name="academyId" required>
                            <x-ui.select id="academyId" name="academyId" wire:model="academyId" placeholder="Select academy" :options="$academies" />
                        </x-ui.field>
                    </div>
                @endif

                @if ($advanceTo !== '')
                    <div class="grid gap-4 lg:grid-cols-3">
                        <x-ui.field label="Reason" for="reasonId" name="reasonId" required>
                            <x-ui.select id="reasonId" name="reasonId" wire:model.live="reasonId" placeholder="Select reason" :options="$reasons" />
                        </x-ui.field>
                        <x-ui.field label="Amount (Rs.)" for="amount" name="amount" required>
                            <x-ui.input id="amount" name="amount" wire:model="amount" inputmode="decimal" />
                        </x-ui.field>
                        @if ($advanceTo !== 'agency')
                            <x-ui.field label="Number of installments" for="installments" name="installments" required>
                                <x-ui.input id="installments" name="installments" type="number" min="1" max="120" wire:model="installments" />
                            </x-ui.field>
                        @endif
                    </div>
                    @if ($needsBill)
                        <x-ui.field label="Validation bill" for="validationBillId" name="validationBillId" required hint="The advance cannot be more than the bill's final amount.">
                            <x-ui.select id="validationBillId" name="validationBillId" wire:model="validationBillId"
                                         :placeholder="$bills === [] ? 'No validation bill for this vehicle' : 'Select validation bill'"
                                         :options="collect($bills)->map(fn ($amount, $id) => 'Bill #'.$id.' · final amount '.number_format($amount, 2))->all()" />
                        </x-ui.field>
                    @endif
                    <x-ui.field label="Remarks" for="remarks" name="remarks" required>
                        <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="3" maxlength="2000" />
                    </x-ui.field>
                    <x-ui.field label="Document" for="document" name="document">
                        <x-ui.file-drop id="document" model="document" accept=".pdf,.jpg,.jpeg,.png" :current="$currentDocument"
                                        :hint="($currentDocument ? 'Optional: replaces the current file. ' : '').'PDF, JPG or PNG, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB; sent with the email.'" />
                    </x-ui.field>
                @endif

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('installments.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">{{ $advanceId ? 'Save changes' : 'Add advance' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="How it is recovered" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li><strong class="text-ink">Staff:</strong> from net salary, the amount divided by the installments each month, from the month it is approved.</li>
                    <li><strong class="text-ink">Vendor:</strong> from the vehicle's diesel bills, one installment a bill, counted once the bill is approved.</li>
                    <li><strong class="text-ink">Agency:</strong> from the agency's own-vehicle bills until cleared.</li>
                </ul>
            </x-ui.card>
            <x-ui.card title="Checked on saving" icon="shield-check">
                <p class="text-sm text-ink-muted">A second active advance for the same staff member or vehicle with the same reason is refused, as in the old system.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
