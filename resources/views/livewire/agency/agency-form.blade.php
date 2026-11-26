<div class="space-y-5">
    <x-ui.page-header banner icon="building" :breadcrumbs="['Billing' => null, 'Agency Management' => route('managements.show', '6'), 'Agencies' => route('agency.index'), ($agencyId ? 'Edit' : 'Add') => null]"
                      :title="$agencyId ? 'Edit agency' : 'Add agency'"
                      :description="$agencyId ? 'Changes keep who added the agency and whether it is approved.' : 'A new agency waits for approval before it is offered where only approved agencies are.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Agency type" for="typeId" name="typeId" required>
                        <x-ui.select id="typeId" name="typeId" wire:model="typeId" placeholder="Select agency type" :options="$types" />
                    </x-ui.field>
                    <x-ui.field label="Name of agency" for="name" name="name" required class="lg:col-span-2">
                        <x-ui.input id="name" name="name" wire:model.live.debounce.500ms="name" maxlength="100" />
                        @if ($auditLinks > 0)
                            <x-ui.alert tone="warning" class="mt-2">{{ $auditLinks }} Manual Audit {{ \Illuminate\Support\Str::plural('entry', $auditLinks) }} name this agency. Manual Audit links agencies by name, so after renaming {{ $auditLinks === 1 ? 'it' : 'they' }} no longer {{ $auditLinks === 1 ? 'shows' : 'show' }} this agency.</x-ui.alert>
                        @endif
                    </x-ui.field>
                </div>

                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Mobile number" for="mobile" name="mobile" required hint="10 digits.">
                        <x-ui.input id="mobile" name="mobile" wire:model="mobile" inputmode="numeric" maxlength="10" />
                    </x-ui.field>
                    <x-ui.field label="PAN of agency" for="pan" name="pan" required hint="Such as ABCDE1234F.">
                        <x-ui.input id="pan" name="pan" wire:model="pan" maxlength="10" class="uppercase" />
                    </x-ui.field>
                    <x-ui.field label="GST number" for="gst" name="gst" required hint="Or NA if the agency has none.">
                        <x-ui.input id="gst" name="gst" wire:model="gst" maxlength="15" class="uppercase" />
                    </x-ui.field>
                </div>

                <x-ui.field label="Address" for="address" name="address" required>
                    <x-ui.textarea id="address" name="address" wire:model="address" rows="2" maxlength="2000" />
                </x-ui.field>

                <fieldset class="grid gap-4 rounded-md border border-line p-4 lg:grid-cols-2">
                    <legend class="px-1 text-sm font-semibold text-ink">Bank account</legend>
                    <x-ui.field label="Bank" for="bank" name="bank" required>
                        <x-ui.select id="bank" name="bank" wire:model="bank" placeholder="Select bank" :options="$banks" />
                    </x-ui.field>
                    <x-ui.field label="Branch name" for="branch" name="branch" required>
                        <x-ui.input id="branch" name="branch" wire:model="branch" maxlength="100" />
                    </x-ui.field>
                    <x-ui.field label="Account number" for="account" name="account" required>
                        <x-ui.input id="account" name="account" wire:model="account" maxlength="100" inputmode="numeric" />
                    </x-ui.field>
                    <x-ui.field label="IFSC code" for="ifsc" name="ifsc" required hint="Such as SBIN0001234.">
                        <x-ui.input id="ifsc" name="ifsc" wire:model="ifsc" maxlength="11" class="uppercase" />
                    </x-ui.field>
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
                    <x-ui.button variant="secondary" :href="route('agency.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $agencyId ? 'Save changes' : 'Save agency' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Checked on saving" icon="shield-check">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>No other agency may have the same name or mobile number.</li>
                    <li>Mobile, PAN, GST and IFSC must have their usual form. On an older agency, values you leave as they were are not re-checked.</li>
                </ul>
            </x-ui.card>
            <x-ui.card title="Where agencies are used" icon="info">
                <p class="text-sm text-ink-muted">Trust-vehicle bills, generator bills, installments and advance deductions choose agencies from this list; Manual Audit names them. A new agency starts as not approved; someone with the approve permission approves it.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
