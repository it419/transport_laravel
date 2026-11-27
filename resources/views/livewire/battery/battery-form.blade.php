<div class="space-y-5">
    <x-ui.page-header banner icon="zap"
                      :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), 'Batteries' => route('battery.index'), ($batteryId ? 'Edit' : 'Add') => null]"
                      :title="$batteryId ? 'Edit battery' : 'Add battery'"
                      description="The battery fitted to one of your academies' trust vehicles: one active battery per vehicle." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required>
                        <x-ui.select id="vehicleId" name="vehicleId" wire:model.live="vehicleId" placeholder="Select vehicle" :options="$vehicles" />
                    </x-ui.field>
                    <x-ui.field label="Battery model" for="modelId" name="modelId" required>
                        <x-ui.select id="modelId" name="modelId" wire:model="modelId" placeholder="Select model" :options="$models" />
                    </x-ui.field>
                    <x-ui.field label="Battery make" for="makeId" name="makeId" required>
                        <x-ui.select id="makeId" name="makeId" wire:model="makeId" placeholder="Select make" :options="$makes" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Serial number" for="serial" name="serial" required>
                        <x-ui.input id="serial" name="serial" wire:model="serial" maxlength="100" autocomplete="off" />
                    </x-ui.field>
                    <x-ui.field label="Odometer reading (km)" for="odoMeter" name="odoMeter" required>
                        <x-ui.input id="odoMeter" name="odoMeter" wire:model="odoMeter" inputmode="numeric" maxlength="7" />
                    </x-ui.field>
                    <x-ui.field label="Purchase date" for="purchaseDate" name="purchaseDate" required>
                        <x-ui.input id="purchaseDate" name="purchaseDate" type="date" wire:model="purchaseDate" max="{{ now()->toDateString() }}" />
                    </x-ui.field>
                </div>
                <x-ui.field label="Bill or photo of the battery" for="document" name="document" :required="! $batteryId">
                    <x-ui.file-drop id="document" model="document" accept=".pdf,.jpg,.jpeg,.png" :current="$current['document']"
                                    :hint="($current['document'] ? 'Replaces the current file. ' : '').'PDF, JPG or PNG.'" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$batteryId ? route('battery.show', $batteryId) : route('battery.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">{{ $batteryId ? 'Save changes' : 'Add battery' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            @if ($occupied)
                <x-ui.card title="This vehicle has a battery" icon="alert-triangle">
                    <p class="text-sm text-ink-muted"><strong class="text-ink">{{ $occupied->rc_number }}</strong> already has an active battery:
                        {{ $occupied->battery_model ?? 'NA' }} · {{ $occupied->battery_make ?? 'NA' }}, serial <span class="tabular-nums text-ink">{{ $occupied->battery_serial_number }}</span>,
                        bought {{ $occupied->purchase_date ?: 'on an unknown date' }}.</p>
                    <p class="mt-2 text-sm text-ink-muted">A vehicle keeps one active battery. To fit a new one, change that battery: the old one stays in its history.</p>
                    @if ($canChange)
                        <div class="mt-3"><x-ui.button size="sm" icon="zap" :href="route('battery.change', $occupied->battery_id)">Change that battery</x-ui.button></div>
                    @endif
                </x-ui.card>
            @else
                <x-ui.card title="Before you save" icon="info">
                    <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                        <li>Only your academies' active, approved trust vehicles are offered, as in the old system.</li>
                        <li>A vehicle keeps one active battery; a serial number is on one active battery only.</li>
                        <li>The battery waits for approval; once approved it can no longer be edited, only changed.</li>
                        @if ($batteryId)<li>The document stays until you upload a new one.</li>@endif
                    </ul>
                </x-ui.card>
            @endif
        </x-slot:aside>
    </x-ui.with-aside>
</div>
