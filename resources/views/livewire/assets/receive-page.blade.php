<div class="space-y-5">
    <x-ui.page-header banner icon="package"
                      :breadcrumbs="['Office' => null, 'Asset Management' => route('managements.show', '9'), 'Stock' => route('assets.index'), 'Receive' => null]"
                      title="Receive stock"
                      description="Everything an academy received on one day: each line is added to that academy's stock of the asset." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" placeholder="Select academy" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Date received" for="date" name="date" required>
                        <x-ui.input id="date" name="date" type="date" wire:model="date" max="{{ now()->toDateString() }}" />
                    </x-ui.field>
                </div>

                <div class="space-y-3">
                    @foreach ($lines as $i => $line)
                        @php($line = is_array($line) ? $line + ['typeId' => null] : ['typeId' => null]) {{-- a tampered line is shown empty; saving refuses it --}}
                        <div class="grid gap-3 rounded-lg border border-line p-3 lg:grid-cols-[1fr_1.3fr_0.6fr_0.6fr_1fr_auto]" wire:key="line-{{ $i }}">
                            <x-ui.field label="Type" :for="'type-'.$i" :name="'lines.'.$i.'.typeId'" required>
                                <x-ui.select :id="'type-'.$i" wire:model.live="lines.{{ $i }}.typeId" placeholder="Type" :options="$types" />
                            </x-ui.field>
                            <x-ui.field label="Asset" :for="'asset-'.$i" :name="'lines.'.$i.'.assetId'" required>
                                <x-ui.select :id="'asset-'.$i" wire:model="lines.{{ $i }}.assetId" :placeholder="$line['typeId'] ? 'Asset' : 'Type first'" :options="$assets[$i] ?? []" />
                            </x-ui.field>
                            <x-ui.field label="Quantity" :for="'qty-'.$i" :name="'lines.'.$i.'.quantity'" required>
                                <x-ui.input :id="'qty-'.$i" wire:model="lines.{{ $i }}.quantity" inputmode="decimal" />
                            </x-ui.field>
                            <x-ui.field label="Cost" :for="'cost-'.$i" :name="'lines.'.$i.'.cost'" required>
                                <x-ui.input :id="'cost-'.$i" wire:model="lines.{{ $i }}.cost" inputmode="decimal" />
                            </x-ui.field>
                            <x-ui.field label="Remarks" :for="'remarks-'.$i" :name="'lines.'.$i.'.remarks'">
                                <x-ui.input :id="'remarks-'.$i" wire:model="lines.{{ $i }}.remarks" maxlength="111" />
                            </x-ui.field>
                            <div class="flex items-end">
                                <x-ui.button variant="secondary" size="sm" wire:click="removeLine({{ $i }})" :aria-label="'Remove line '.($i + 1)">Remove</x-ui.button>
                            </div>
                        </div>
                    @endforeach
                    @if (count($lines) < \App\Livewire\Assets\ReceivePage::MAX_LINES)
                        <x-ui.button variant="secondary" size="sm" icon="package" wire:click="addLine">Add a line</x-ui.button>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('assets.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">Record receipt</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="How it is recorded" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>Each line adds its quantity to the academy's stock of that asset and replaces its cost, as in the old system.</li>
                    <li>An asset the academy did not have yet gets a new stock row.</li>
                    <li>Every line gets a "Received" entry in that row's history with the date and remarks.</li>
                    <li>Many lines at once? <a href="{{ route('assets.import') }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">Import a CSV</a>.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
