<div class="space-y-5">
    <x-ui.page-header banner icon="upload"
                      :breadcrumbs="['Routes' => null, 'Route Management' => route('managements.show', '24'), 'Villages' => route('places.index', 'village'), 'Import' => null]"
                      title="Import places"
                      description="States, districts, blocks and villages from the government list, in one CSV. You see what would be added first; nothing is added twice." />

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card>
                <form wire:submit="preview" class="grid gap-4">
                    <x-ui.field label="CSV file" for="file" name="file" required>
                        <x-ui.file-drop id="file" model="file" accept=".csv,.txt" hint="Up to 20,000 rows, UTF-8." />
                    </x-ui.field>
                    <div class="flex justify-end gap-2 border-t border-line pt-4">
                        <x-ui.button variant="secondary" :href="route('places.index', 'village')">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="secondary" wire:loading.attr="disabled" wire:target="preview,file">Preview</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($preview)
                <x-ui.card title="What the file would do" icon="clipboard">
                    <dl class="grid gap-3 text-sm sm:grid-cols-4">
                        @foreach (\App\Services\Stoppages\Places::KINDS as $key => $kk)
                            <div class="rounded-md border border-line px-3 py-2">
                                <dt class="text-ink-subtle">{{ $kk['plural'] }}</dt>
                                <dd class="text-ink"><strong class="tabular-nums">{{ $preview['added'][$key] }}</strong> new · <span class="tabular-nums">{{ $preview['existing'][$key] }}</span> already there</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($preview['errors'] !== [])
                        <x-ui.alert tone="warning" class="mt-4">{{ $preview['error_count'] }} {{ $preview['error_count'] === 1 ? 'row is' : 'rows are' }} skipped: {{ implode(' ', array_slice($preview['errors'], 0, 5)) }}{{ $preview['error_count'] > 5 ? ' …' : '' }}</x-ui.alert>
                    @endif
                    @if ($preview['lines'] !== [])
                        <p class="mt-4 text-xs font-medium uppercase tracking-wide text-ink-subtle">New{{ array_sum($preview['added']) > count($preview['lines']) ? ' (first '.count($preview['lines']).')' : '' }}</p>
                        <ul class="mt-2 grid gap-1 text-sm text-ink sm:grid-cols-2">
                            @foreach ($preview['lines'] as $line)<li>{{ $line }}</li>@endforeach
                        </ul>
                    @endif
                    <div class="mt-4 flex justify-end">
                        <x-ui.button icon="check" wire:click="import" wire:loading.attr="disabled" wire:target="import" :disabled="array_sum($preview['added']) === 0">Import {{ array_sum($preview['added']) }} new {{ array_sum($preview['added']) === 1 ? 'place' : 'places' }}</x-ui.button>
                    </div>
                </x-ui.card>
            @endif
        </div>
        <x-slot:aside>
            <x-ui.card title="The file" icon="file-text">
                <p class="text-sm text-ink-muted">Eight columns, a header line first (the old system's format):</p>
                <ol class="mt-2 list-decimal space-y-0.5 pl-5 text-sm text-ink-muted">
                    <li>State code</li><li>State name</li><li>District code</li><li>District name</li><li>Block code</li><li>Block name</li><li>Village code</li><li>Village name</li>
                </ol>
                <p class="mt-3 text-xs text-ink-subtle">A state is matched by its name; a district, block or village by code and name in its parent. District names are stored in capitals. A row without a block or village adds only what it has.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
