@php use App\Queries\Fuel\FuelQuery; use Illuminate\Support\Carbon; @endphp
<div class="space-y-5">
    <x-ui.page-header banner icon="fuel" :breadcrumbs="['Fuel & Billing' => null, 'Fuel Management' => route('managements.show', '51'), 'Fuel entries' => route('fuel.entries.index'), ($entryId ? 'Edit' : 'Record') => null]"
                      :title="$entryId ? 'Edit fuel entry' : 'Record fuel'"
                      description="Fuel received into a station's tank, or issued to a vehicle, a generator or a department." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Station" for="stationId" name="stationId" required>
                        <x-ui.select id="stationId" name="stationId" wire:model.live="stationId" placeholder="Select station" :options="$stations" />
                    </x-ui.field>
                    <x-ui.field label="Entry" for="issueType" name="issueType" required>
                        <x-ui.select id="issueType" name="issueType" wire:model.live="issueType" placeholder="Receive or issue" :options="['1' => 'Receive into the tank', '2' => 'Issue fuel']" />
                    </x-ui.field>
                    <x-ui.field label="Fuel" for="fuelType" name="fuelType" required>
                        <x-ui.select id="fuelType" name="fuelType" wire:model="fuelType" :options="FuelQuery::FUELS" />
                    </x-ui.field>
                </div>

                @if ($issueType === '1')
                    <div class="grid gap-4 border-t border-line pt-5 lg:grid-cols-4">
                        <x-ui.field label="Litres received" for="quantity" name="quantity" required>
                            <x-ui.input id="quantity" name="quantity" wire:model.live.debounce.400ms="quantity" inputmode="decimal" />
                        </x-ui.field>
                        <x-ui.field label="Rate (₹ per litre)" for="rate" name="rate" required>
                            <x-ui.input id="rate" name="rate" wire:model.live.debounce.400ms="rate" inputmode="decimal" />
                        </x-ui.field>
                        <x-ui.field label="Amount (₹)" for="amount" name="amount" required hint="Filled in from litres × rate; change it to match the bill.">
                            <x-ui.input id="amount" name="amount" wire:model="amount" inputmode="decimal" />
                        </x-ui.field>
                        <x-ui.field label="Pump meter" for="meter" name="meter" required>
                            <x-ui.input id="meter" name="meter" wire:model="meter" inputmode="decimal" />
                        </x-ui.field>
                    </div>
                @elseif ($issueType === '2')
                    <div class="grid gap-4 border-t border-line pt-5 lg:grid-cols-2">
                        <x-ui.field label="Issue to" for="issueTo" name="issueTo" required>
                            <x-ui.select id="issueTo" name="issueTo" wire:model.live="issueTo" placeholder="Select" :options="FuelQuery::ISSUE_TO" />
                        </x-ui.field>
                        <x-ui.field :label="match ($issueTo) { 'Vehicles' => 'Vehicle', 'Generators' => 'Generator', 'Others' => 'Department', default => 'Choose what it is issued to' }" for="targetId" name="targetId" required>
                            <x-ui.select id="targetId" name="targetId" wire:model.live="targetId" placeholder="Select" :options="$targets" :disabled="$issueTo === ''" />
                        </x-ui.field>
                    </div>
                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-ui.field label="Litres issued" for="quantity" name="quantity" required :hint="$issueTo === 'Vehicles' ? 'At most '.FuelQuery::VEHICLE_MAX.' litres.' : null">
                            <x-ui.input id="quantity" name="quantity" wire:model="quantity" inputmode="decimal" />
                        </x-ui.field>
                        @if ($issueTo === 'Vehicles')
                            <x-ui.field label="Odometer (km)" for="meter" name="meter" required>
                                <x-ui.input id="meter" name="meter" wire:model="meter" inputmode="decimal" />
                            </x-ui.field>
                        @else
                            <x-ui.field label="Reference" for="meter" name="meter" hint="Indent number, payment details or a note (optional).">
                                <x-ui.input id="meter" name="meter" wire:model="meter" maxlength="111" />
                            </x-ui.field>
                        @endif
                    </div>
                @endif

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('fuel.entries.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $entryId ? 'Save changes' : 'Save entry' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            @if ($lastOdometer)
                <x-ui.card title="This vehicle's last fill" icon="bus">
                    <p class="text-2xl font-semibold tabular-nums">{{ number_format($lastOdometer['reading']) }} km</p>
                    <p class="text-sm text-ink-muted">on {{ Carbon::parse($lastOdometer['date'])->format('d M Y, H:i') }}. The new odometer cannot be lower.</p>
                </x-ui.card>
            @elseif ($lastPump)
                <x-ui.card title="Last receipt's pump meter" icon="fuel">
                    <p class="text-2xl font-semibold tabular-nums">{{ number_format($lastPump['reading'], 1) }}</p>
                    <p class="text-sm text-ink-muted">on {{ Carbon::parse($lastPump['date'])->format('d M Y, H:i') }}. The new reading cannot be lower.</p>
                </x-ui.card>
            @endif
            @if ($station)
                <x-ui.card title="Station" icon="fuel">
                    <p class="font-medium">{{ $station->station }}</p>
                    <p class="text-sm text-ink-muted">Tank {{ FuelQuery::number($station->capacity) !== null ? number_format(FuelQuery::number($station->capacity)) : $station->capacity }} L · {{ $station->academy_name }}</p>
                </x-ui.card>
            @endif
            <x-ui.card title="Checks on saving" icon="info">
                <ul class="space-y-2 text-sm text-ink-muted">
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Litres, rate and readings are plain numbers (no sums like 1000+500).</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />A vehicle fill is at most {{ FuelQuery::VEHICLE_MAX }} L; anything else at most the tank.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The odometer and the pump meter never go back.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
