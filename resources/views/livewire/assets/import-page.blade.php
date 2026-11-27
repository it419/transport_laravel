<div class="space-y-5">
    <x-ui.page-header banner icon="upload"
                      :breadcrumbs="['Office' => null, 'Asset Management' => route('managements.show', '9'), 'Stock' => route('assets.index'), 'Import' => null]"
                      title="Import received stock"
                      description="Upload the template filled in; check the preview, then save. Each good row is received exactly as on the Receive page." />

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card>
                <form wire:submit="preview" class="grid gap-5">
                    <x-ui.field label="CSV file" for="file" name="file" required>
                        <x-ui.file-drop id="file" model="file" accept=".csv" :hint="'The template\'s columns; up to '.\App\Services\Assets\StockImport::MAX_ROWS.' rows, 1 MB.'" />
                    </x-ui.field>
                    <x-ui.field label="Date received" for="date" name="date" required hint="Recorded on every row.">
                        <x-ui.input id="date" name="date" type="date" wire:model="date" max="{{ now()->toDateString() }}" class="sm:max-w-56" />
                    </x-ui.field>
                    <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-4">
                        <x-ui.button variant="secondary" :href="route('assets.index')">Cancel</x-ui.button>
                        <x-ui.button variant="secondary" type="submit" wire:loading.attr="disabled" wire:target="preview,file">Check the file</x-ui.button>
                        @if ($ready > 0)
                            <x-ui.button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save,file">Save {{ $ready }} {{ $ready === 1 ? 'row' : 'rows' }}</x-ui.button>
                        @endif
                    </div>
                </form>
            </x-ui.card>

            @if ($rows !== [])
                <x-ui.table>
                    <x-slot:toolbar>
                        <h2 class="text-sm font-semibold text-ink">Preview</h2>
                        <x-ui.badge tone="success" dot>{{ $ready }} {{ $ready === 1 ? 'row' : 'rows' }} ready</x-ui.badge>
                        @if ($failed > 0)
                            <x-ui.badge tone="danger" dot>{{ $failed }} with a problem (not saved)</x-ui.badge>
                        @endif
                    </x-slot:toolbar>
                    <thead><tr>
                        <th scope="col" class="w-14">Line</th><th scope="col">Academy</th><th scope="col">Asset</th>
                        <th scope="col" class="text-right">Quantity</th><th scope="col" class="text-right">Cost</th><th scope="col">Room / remarks</th><th scope="col">Check</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="row-{{ $row['line'] }}" @class(['bg-red-50/60 dark:bg-red-500/5' => $row['error'] !== null])>
                                <td class="tabular-nums text-ink-subtle">{{ $row['line'] }}</td>
                                <td>{{ $row['academy'] }}</td>
                                <td>{{ $row['asset'] }} <span class="block text-xs text-ink-subtle">{{ $row['type'] }}</span></td>
                                <td class="text-right tabular-nums">{{ $row['quantity'] }}</td>
                                <td class="text-right tabular-nums">{{ $row['cost'] }}</td>
                                <td class="text-ink-muted">{{ trim($row['room'].' '.($row['room'] !== '' && $row['remarks'] !== '' ? '·' : '').' '.$row['remarks']) ?: '—' }}</td>
                                <td>
                                    @if ($row['error'] === null)
                                        <x-ui.badge tone="success" dot>Ready</x-ui.badge>
                                    @else
                                        <span class="text-sm text-red-700 dark:text-red-300">{{ $row['error'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.table>
            @endif
        </div>

        <x-slot:aside>
            <x-ui.card title="The template" icon="file-text">
                <p class="text-sm text-ink-muted">Columns, in this order: {{ implode(', ', \App\Services\Assets\StockImport::HEADERS) }}.</p>
                <ul class="mt-2 list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>Academy, type and asset by their names as in the lists (capitals and spaces do not matter); only active ones.</li>
                    <li>Quantity above zero and cost as numbers, up to 2 decimals; an empty cost is 0.</li>
                    <li>Room is used only when the academy did not have the asset yet.</li>
                    <li>Only your academies.</li>
                </ul>
                <x-ui.button class="mt-4" variant="secondary" icon="arrow-up-right" :href="route('assets.import.template')">Download the template</x-ui.button>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
