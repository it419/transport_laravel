<div class="space-y-5">
    <x-ui.page-header banner icon="bus"
                      :breadcrumbs="['People' => null, 'Conductor Management' => route('managements.show', '2'), 'Assign contract conductor' => null]"
                      title="Put a conductor on a contract vehicle"
                      description="An approved conductor of your academies who is on no vehicle. A vehicle that already has one gets the new conductor in his place." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Conductor" for="conductorId" name="conductorId" required>
                        <x-ui.select id="conductorId" name="conductorId" wire:model="conductorId" placeholder="Select conductor" :options="$conductors" />
                    </x-ui.field>
                    <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required>
                        <x-ui.select id="vehicleId" name="vehicleId" wire:model.live="vehicleId" placeholder="Select vehicle" :options="$vehicles" />
                    </x-ui.field>
                </div>
                @if ($chosen && $chosen['conductor'])
                    <x-ui.alert tone="warning"><strong>{{ $chosen['conductor'] }}</strong> is on {{ $chosen['rc'] }} now. Saving takes him off it (logged) and puts the chosen conductor on.</x-ui.alert>
                @endif
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('conductor.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $chosen && $chosen['conductor'] ? 'Replace and assign' : 'Assign' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="How it works" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>{{ count($conductors) }} approved {{ count($conductors) === 1 ? 'conductor is' : 'conductors are' }} on no vehicle.</li>
                    <li>A conductor is on one vehicle at a time.</li>
                    <li>The vehicle's conductor changes are counted, as in the old system.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
