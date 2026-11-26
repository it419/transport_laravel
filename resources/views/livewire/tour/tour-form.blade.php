<div class="space-y-5">
    <x-ui.page-header banner icon="map" :breadcrumbs="['Routes & Students' => null, 'Special Tour/Trip' => route('managements.show', '48'), 'Tour listing' => route('tour.index'), ($tourId ? 'Edit' : 'Add') => null]"
                      :title="$tourId ? 'Edit tour' : 'Add a tour'"
                      description="A tour or trip outside the daily routes, with the hired vehicle's vendor. It waits for approval; approved tours can no longer be edited." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <fieldset class="grid gap-4">
                    <legend class="mb-1 text-sm font-semibold text-ink">Tour</legend>
                    <div class="grid gap-4 lg:grid-cols-3">
                        <x-ui.field label="Academy" for="academyId" name="academyId" required>
                            <x-ui.select id="academyId" name="academyId" wire:model.live="academyId" placeholder="Select academy" :options="$academies" />
                        </x-ui.field>
                        <x-ui.field label="Tour type" for="typeId" name="typeId" required>
                            <x-ui.select id="typeId" name="typeId" wire:model="typeId" placeholder="Select tour type" :options="$types" />
                        </x-ui.field>
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.field label="From date" for="fromDate" name="fromDate" required>
                                <x-ui.input id="fromDate" name="fromDate" type="date" wire:model.live.blur="fromDate" />
                            </x-ui.field>
                            <x-ui.field label="To date" for="toDate" name="toDate" required>
                                <x-ui.input id="toDate" name="toDate" type="date" wire:model="toDate" :min="$fromDate ?: null" />
                            </x-ui.field>
                        </div>
                    </div>
                    <div class="grid gap-4 lg:grid-cols-[1fr_1fr_12rem_8rem_8rem]">
                        <x-ui.field label="Tour from" for="fromTour" name="fromTour" required>
                            <x-ui.input id="fromTour" name="fromTour" wire:model="fromTour" maxlength="111" placeholder="Starting place" />
                        </x-ui.field>
                        <x-ui.field label="Tour to" for="toTour" name="toTour" required>
                            <x-ui.input id="toTour" name="toTour" wire:model="toTour" maxlength="111" placeholder="Destination" />
                        </x-ui.field>
                        <x-ui.field label="Vehicle number" for="vehicleNo" name="vehicleNo" required>
                            <x-ui.input id="vehicleNo" name="vehicleNo" wire:model.live.blur="vehicleNo" maxlength="55" placeholder="PB65AA1111" />
                        </x-ui.field>
                        <x-ui.field label="Distance (km)" for="distance" name="distance" required>
                            <x-ui.input id="distance" name="distance" wire:model="distance" inputmode="decimal" placeholder="320" />
                        </x-ui.field>
                        <x-ui.field label="Seats" for="seatCapacity" name="seatCapacity" required>
                            <x-ui.input id="seatCapacity" name="seatCapacity" wire:model="seatCapacity" inputmode="numeric" placeholder="32" />
                        </x-ui.field>
                    </div>
                </fieldset>

                <fieldset class="grid gap-4 border-t border-line pt-5">
                    <legend class="mb-1 text-sm font-semibold text-ink">Vendor and payment</legend>
                    <div class="grid gap-4 lg:grid-cols-3">
                        <x-ui.field label="Vendor name" for="vendor" name="vendor" required>
                            <x-ui.input id="vendor" name="vendor" wire:model="vendor" maxlength="111" />
                        </x-ui.field>
                        <x-ui.field label="Vendor mobile" for="vendorContact" name="vendorContact" required>
                            <x-ui.input id="vendorContact" name="vendorContact" wire:model="vendorContact" inputmode="numeric" maxlength="10" placeholder="10 digits" />
                        </x-ui.field>
                        <x-ui.field label="Amount (₹)" for="amount" name="amount" required>
                            <x-ui.input id="amount" name="amount" wire:model="amount" inputmode="decimal" placeholder="15000" />
                        </x-ui.field>
                    </div>
                    <div class="grid gap-4 lg:grid-cols-[1fr_1fr_12rem_1fr]">
                        <x-ui.field label="Bank" for="vendorBankId" name="vendorBankId" required>
                            <x-ui.select id="vendorBankId" name="vendorBankId" wire:model="vendorBankId" placeholder="Select bank" :options="$banks" />
                        </x-ui.field>
                        <x-ui.field label="Account number" for="vendorAccount" name="vendorAccount" required>
                            <x-ui.input id="vendorAccount" name="vendorAccount" wire:model="vendorAccount" maxlength="111" inputmode="numeric" />
                        </x-ui.field>
                        <x-ui.field label="IFSC" for="vendorIfsc" name="vendorIfsc" required>
                            <x-ui.input id="vendorIfsc" name="vendorIfsc" wire:model="vendorIfsc" maxlength="11" class="uppercase" placeholder="PUNB0123400" />
                        </x-ui.field>
                        <x-ui.field label="Bank branch" for="vendorBranch" name="vendorBranch" required>
                            <x-ui.input id="vendorBranch" name="vendorBranch" wire:model="vendorBranch" maxlength="111" />
                        </x-ui.field>
                    </div>
                </fieldset>

                <fieldset class="grid gap-4 border-t border-line pt-5 lg:grid-cols-2">
                    <legend class="mb-1 text-sm font-semibold text-ink">Remarks and document</legend>
                    <x-ui.field label="Remarks" for="remarks" name="remarks" required>
                        <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="4" maxlength="111" placeholder="Purpose of the tour (up to 111 characters)" />
                    </x-ui.field>
                    <x-ui.field label="Bill or document" for="document" name="document" :required="! $tourId">
                        <x-ui.file-drop id="document" model="document" accept=".pdf,.jpg,.jpeg,.png" :current="$currentDocument"
                                        :hint="'JPG, PNG or PDF, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'.($currentDocument ? ' Leave empty to keep the current file.' : '')" />
                    </x-ui.field>
                </fieldset>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('tour.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">{{ $tourId ? 'Save changes' : 'Save tour' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            @if ($duplicates !== [])
                <x-ui.alert tone="warning" title="Possible duplicate">
                    {{ count($duplicates) === 1 ? 'A tour' : count($duplicates).' tours' }} of {{ $academyName }} with this vehicle starting the same day {{ count($duplicates) === 1 ? 'is' : 'are' }} already entered:
                    <ul class="mt-2 space-y-1">
                        @foreach ($duplicates as $dup)
                            <li wire:key="dup-{{ $dup['tour_id'] }}">
                                <a href="{{ route('tour.show', $dup['tour_id']) }}" target="_blank" rel="noopener" class="font-medium underline">Tour {{ $dup['tour_id'] }}</a>
                                to {{ $dup['to_tour'] }}, entered {{ \Illuminate\Support\Carbon::parse($dup['added_date'])->format('d M Y') }}
                            </li>
                        @endforeach
                    </ul>
                </x-ui.alert>
            @endif

            <x-ui.card title="This financial year" icon="chart" info="Active tours of the academy entered since 1 April. Distances and amounts that are not plain numbers (old entries) are not added.">
                @if ($summary === null)
                    <p class="text-sm text-ink-subtle">Choose an academy to see its tours this year.</p>
                @else
                    <p class="text-sm text-ink-muted">{{ $academyName }}, since {{ \Illuminate\Support\Carbon::parse($summary['since'])->format('d M Y') }}{{ $tourId ? ', besides this one' : '' }}</p>
                    <dl class="mt-3 grid grid-cols-3 gap-3">
                        <div><dt class="text-xs text-ink-subtle">Tours</dt><dd class="text-xl font-semibold tabular-nums">{{ $summary['tours'] }}</dd></div>
                        <div><dt class="text-xs text-ink-subtle">Km</dt><dd class="text-xl font-semibold tabular-nums">{{ number_format($summary['km']) }}</dd></div>
                        <div><dt class="text-xs text-ink-subtle">Amount</dt><dd class="text-xl font-semibold tabular-nums">{{ \App\Queries\Tour\TourQuery::money((string) $summary['amount']) }}</dd></div>
                    </dl>
                @endif
            </x-ui.card>

            <x-ui.card title="Before saving" icon="info">
                <ul class="space-y-2 text-sm text-ink-muted">
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The vendor's mobile is 10 digits and the IFSC 11 characters (4 letters, 0, 6 letters or digits).</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The bank comes from the Banks list; ask Software Management to add a missing one.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Attach the vendor's bill or the approval letter.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />After approval the tour is locked.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
