<div class="space-y-5">
    <x-ui.page-header banner icon="user" :breadcrumbs="['Office' => null, 'Software Management' => route('managements.show', '46'), 'Brokers' => route('software.brokers.index'), ($id ? 'Edit' : 'Add') => null]"
                      :title="$id ? 'Edit broker' : 'Add broker'" description="Insurance brokers chosen on vehicle insurance." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                @if ($lost)
                    <x-ui.alert tone="warning">The old system could not store this broker's mobile number. Enter it again to keep it.</x-ui.alert>
                @endif
                <x-ui.field label="Broker name" for="name" name="name" required>
                    <x-ui.input id="name" name="name" wire:model="name" maxlength="111" autocomplete="off" />
                </x-ui.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Mobile number" for="mobile" name="mobile" required hint="10 digits; another broker cannot have the same number.">
                        <x-ui.input id="mobile" name="mobile" wire:model="mobile" inputmode="numeric" maxlength="14" autocomplete="off" icon="phone" />
                    </x-ui.field>
                    <x-ui.field label="Email" for="email" name="email" required>
                        <x-ui.input id="email" name="email" type="email" wire:model="email" maxlength="111" autocomplete="off" />
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('software.brokers.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $id ? 'Save changes' : 'Save broker' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Brokers" icon="briefcase">
                <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ number_format($activeCount) }}</span> active brokers</p>
                <p class="mt-3 text-sm text-ink-muted">Mobile numbers are kept in full here. The old system's mobile column is too small for a 10-digit number, so it shows a placeholder there.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
