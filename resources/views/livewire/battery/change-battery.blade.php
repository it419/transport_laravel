@php($age = $old->purchase_date && strtotime((string) $old->purchase_date) ? (int) floor((now()->getTimestamp() - strtotime((string) $old->purchase_date)) / 86400) : null)
<div class="space-y-5">
    <x-ui.page-header banner icon="zap"
                      :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), 'Batteries' => route('battery.index'), $old->rc_number => route('battery.show', $old->battery_id), 'Change' => null]"
                      :title="'Change the battery of '.$old->rc_number"
                      description="The battery fitted now goes to the history; the new one takes its place on the vehicle." />

    <x-ui.with-aside>
        <x-ui.card title="The new battery" icon="zap">
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Battery model" for="modelId" name="modelId" required>
                        <x-ui.select id="modelId" name="modelId" wire:model="modelId" placeholder="Select model" :options="$models" />
                    </x-ui.field>
                    <x-ui.field label="Battery make" for="makeId" name="makeId" required>
                        <x-ui.select id="makeId" name="makeId" wire:model="makeId" placeholder="Select make" :options="$makes" />
                    </x-ui.field>
                    <x-ui.field label="Serial number" for="serial" name="serial" required>
                        <x-ui.input id="serial" name="serial" wire:model="serial" maxlength="100" autocomplete="off" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Odometer reading (km)" for="odoMeter" name="odoMeter" required>
                        <x-ui.input id="odoMeter" name="odoMeter" wire:model="odoMeter" inputmode="numeric" maxlength="7" />
                    </x-ui.field>
                    <x-ui.field label="Purchase date" for="purchaseDate" name="purchaseDate" required>
                        <x-ui.input id="purchaseDate" name="purchaseDate" type="date" wire:model="purchaseDate" max="{{ now()->toDateString() }}" />
                    </x-ui.field>
                    <x-ui.field label="Bill or photo" for="document" name="document">
                        <x-ui.file-drop id="document" model="document" accept=".pdf,.jpg,.jpeg,.png" hint="Optional. PDF, JPG or PNG." />
                    </x-ui.field>
                </div>
                <x-ui.field :label="$needsReason ? 'Reason for changing it early' : 'Reason for changing it'" for="reason" name="reason" :required="$needsReason">
                    <x-ui.textarea id="reason" name="reason" wire:model="reason" rows="3" maxlength="1000"
                                   :placeholder="$needsReason ? 'The battery is less than 1.5 years old: why is it being changed?' : 'Optional'" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('battery.show', $old->battery_id)">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">Change battery</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Fitted now" icon="clipboard">
                <dl class="grid gap-3 text-sm">
                    @foreach (['Model · make' => ($old->battery_model ?? 'NA').' · '.($old->battery_make ?? 'NA'), 'Serial number' => $old->battery_serial_number ?: 'NA',
                        'Odometer' => $old->odo_meter, 'Purchased' => $old->purchase_date ?: 'Unknown', 'Age' => $age !== null ? number_format($age).' days' : 'Unknown',
                        'Approval' => \App\Queries\Battery\BatteryQuery::approvalLabel($old->battery_approval_status)] as $label => $value)
                        <div class="flex justify-between gap-3"><dt class="text-ink-subtle">{{ $label }}</dt><dd class="text-right tabular-nums text-ink">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if ($needsReason)
                    <div class="mt-4"><x-ui.alert tone="warning">This battery is less than 1.5 years old: a reason is required, as in the old system.</x-ui.alert></div>
                @endif
            </x-ui.card>
            <x-ui.card title="What happens" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>The battery fitted now, with its document, is kept in the history with your name and the reason.</li>
                    <li>A voucher for the change can be printed from the battery's page.</li>
                    <li>The new battery waits for approval, even if the old one was approved.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
