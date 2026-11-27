<div class="space-y-5">
    <x-ui.page-header banner icon="receipt"
                      :breadcrumbs="['Billing' => null, 'Generator Management' => route('managements.show', '43'), 'Bills' => route('generators.bills.index'), ($billId ? 'Edit' : 'Add') => null]"
                      :title="$billId ? 'Edit generator bill' : 'Add generator bill'"
                      description="Each line is the quantity and the amount on the paper bill; the rate and the total are worked out. A bill can change until the inspector approves it." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Generator" for="generatorId" name="generatorId" required>
                        <x-ui.select id="generatorId" name="generatorId" wire:model.live="generatorId" placeholder="Select generator" :options="$generators" />
                    </x-ui.field>
                    <x-ui.field label="Work type" for="workTypeId" name="workTypeId" required>
                        <x-ui.select id="workTypeId" name="workTypeId" wire:model.live="workTypeId" placeholder="Select work type" :options="$workTypes" />
                    </x-ui.field>
                    <x-ui.field label="Sub work type" for="subWorkTypeId" name="subWorkTypeId" :required="$subWorkTypes !== []">
                        <x-ui.select id="subWorkTypeId" name="subWorkTypeId" wire:model="subWorkTypeId" :placeholder="$subWorkTypes === [] ? 'None for this work type' : 'Select sub work type'" :options="$subWorkTypes" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-4">
                    <x-ui.field label="Agency" for="agencyId" name="agencyId" required class="lg:col-span-2">
                        <x-ui.select id="agencyId" name="agencyId" wire:model="agencyId" placeholder="Select agency" :options="$agencies" />
                    </x-ui.field>
                    <x-ui.field label="Bill number" for="billNumber" name="billNumber" required>
                        <x-ui.input id="billNumber" name="billNumber" wire:model="billNumber" maxlength="255" />
                    </x-ui.field>
                    <x-ui.field label="Bill date" for="billDate" name="billDate" required>
                        <x-ui.input id="billDate" name="billDate" type="date" wire:model="billDate" max="{{ now()->toDateString() }}" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-4">
                    <x-ui.field label="Estimate title" for="estimateTitle" name="estimateTitle" required class="lg:col-span-2">
                        <x-ui.input id="estimateTitle" name="estimateTitle" wire:model="estimateTitle" maxlength="255" />
                    </x-ui.field>
                    <x-ui.field label="Payment mode" for="paymentMode" name="paymentMode">
                        <x-ui.select id="paymentMode" name="paymentMode" wire:model="paymentMode" placeholder="Not given" :options="\App\Queries\Generators\GeneratorQuery::PAYMENT_MODES" />
                    </x-ui.field>
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.field label="Last reading" for="lastMeterReading" name="lastMeterReading">
                            <x-ui.input id="lastMeterReading" name="lastMeterReading" wire:model="lastMeterReading" inputmode="numeric" />
                        </x-ui.field>
                        <x-ui.field label="Reading" for="meterReading" name="meterReading">
                            <x-ui.input id="meterReading" name="meterReading" wire:model="meterReading" inputmode="numeric" />
                        </x-ui.field>
                    </div>
                </div>

                <div class="space-y-3">
                    <p class="text-sm font-medium text-ink">Lines</p>
                    @error('lines') <p class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                    @foreach ($lines as $i => $line)
                        @php($line = is_array($line) ? $line + ['quantity' => '', 'amount' => ''] : ['quantity' => '', 'amount' => ''])
                        @php($rate = is_numeric($line['quantity']) && (float) $line['quantity'] > 0 && is_numeric($line['amount']) ? number_format((float) $line['amount'] / (float) $line['quantity'], 2) : '—')
                        <div class="grid gap-3 rounded-lg border border-line p-3 lg:grid-cols-[1.6fr_0.7fr_0.9fr_0.6fr_1.2fr_auto]" wire:key="line-{{ $i }}">
                            <x-ui.field label="Material" :for="'material-'.$i" :name="'lines.'.$i.'.materialId'" required>
                                <x-ui.select :id="'material-'.$i" wire:model="lines.{{ $i }}.materialId" placeholder="Select material" :options="$materials" />
                            </x-ui.field>
                            <x-ui.field label="Quantity" :for="'qty-'.$i" :name="'lines.'.$i.'.quantity'" required>
                                <x-ui.input :id="'qty-'.$i" wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" inputmode="decimal" />
                            </x-ui.field>
                            <x-ui.field label="Amount (Rs.)" :for="'amount-'.$i" :name="'lines.'.$i.'.amount'" required>
                                <x-ui.input :id="'amount-'.$i" wire:model.live.debounce.400ms="lines.{{ $i }}.amount" inputmode="decimal" />
                            </x-ui.field>
                            <div><p class="text-sm font-medium text-ink">Rate</p><p class="mt-2 tabular-nums text-ink-muted">{{ $rate }}</p></div>
                            <x-ui.field label="Remarks" :for="'remarks-'.$i" :name="'lines.'.$i.'.remarks'">
                                <x-ui.input :id="'remarks-'.$i" wire:model="lines.{{ $i }}.remarks" maxlength="500" />
                            </x-ui.field>
                            <div class="flex items-end"><x-ui.button variant="secondary" size="sm" wire:click="removeLine({{ $i }})" :aria-label="'Remove line '.($i + 1)">Remove</x-ui.button></div>
                        </div>
                    @endforeach
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        @if (count($lines) < \App\Livewire\Generators\BillForm::MAX_LINES)
                            <x-ui.button variant="secondary" size="sm" icon="package" wire:click="addLine">Add a line</x-ui.button>
                        @endif
                        <p class="text-sm text-ink-muted">Total <span class="text-lg font-semibold tabular-nums text-ink">Rs. {{ number_format($total, 2) }}</span></p>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Total expense in this work type (Rs.)" for="expenseWorkType" name="expenseWorkType">
                        <x-ui.input id="expenseWorkType" name="expenseWorkType" wire:model="expenseWorkType" inputmode="decimal" />
                    </x-ui.field>
                    <x-ui.field label="Total expense on the generator (Rs.)" for="expenseGenerator" name="expenseGenerator">
                        <x-ui.input id="expenseGenerator" name="expenseGenerator" wire:model="expenseGenerator" inputmode="decimal" />
                    </x-ui.field>
                </div>

                <div class="grid gap-4 lg:grid-cols-3">
                    @foreach (['billCopy' => ['Bill copy', 'bill_copy'], 'logBookCopy' => ['Log book copy', 'log_book_copy'], 'otherDocument' => ['Any other document', 'anyother_document']] as $property => [$label, $kind])
                        <x-ui.field :label="$label" :for="$property" :name="$property">
                            <x-ui.file-drop :id="$property" :model="$property" accept=".pdf,.jpg,.jpeg,.png" :current="$current[$kind] ?? null"
                                            :hint="(isset($current[$kind]) ? 'Replaces the current file. ' : '').'PDF, JPG or PNG.'" />
                        </x-ui.field>
                    @endforeach
                </div>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$billId ? route('generators.bills.show', $billId) : route('generators.bills.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,billCopy,logBookCopy,otherDocument">{{ $billId ? 'Save changes' : 'Add bill' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Generator" icon="info">
                @if ($generator)
                    <p class="text-sm text-ink">{{ $generator['academy'] }}</p>
                    <p class="text-sm text-ink-muted">{{ $generator['zone'] }} · {{ $generator['manufacturer'] }} · {{ $generator['kva'] }} kVA</p>
                    <p class="mt-3 text-sm text-ink-muted">
                        @if ($lastReading)
                            Last meter reading: <span class="font-medium tabular-nums text-ink">{{ number_format((int) $lastReading->meter_reading) }}</span>
                            <span class="block text-xs text-ink-subtle">on bill {{ $lastReading->bill_number }} of {{ \Illuminate\Support\Carbon::parse($lastReading->bill_date)->format('d-m-Y') }}</span>
                        @else
                            No earlier bill has a meter reading.
                        @endif
                    </p>
                    <p class="mt-3 text-xs text-ink-subtle">The bill's zone and academy are the generator's.</p>
                @else
                    <p class="text-sm text-ink-muted">Choose a generator to see where it is and its last meter reading.</p>
                @endif
            </x-ui.card>
            <x-ui.card title="How the money is worked out" icon="shield-check">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>Each line's rate is its amount divided by its quantity.</li>
                    <li>The bill's total is the sum of the lines' amounts, worked out on saving.</li>
                    <li>The old system keeps quantities as whole numbers; the amount is kept exactly.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
