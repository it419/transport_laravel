@php
    use App\Services\Notification\BulkMessages;
@endphp
<div class="space-y-5">
    <x-ui.page-header banner icon="message" :breadcrumbs="['Office' => null, 'Notification Management' => route('managements.show', '18'), 'Bulk message' => null]"
                      title="Bulk WhatsApp message"
                      description="A document with a message to every mobile number in a CSV file, sent 25 at a time.">
        <x-ui.button variant="secondary" icon="chart" :href="route('notification.bulk.log')">Bulk message log</x-ui.button>
    </x-ui.page-header>

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-5 lg:grid-cols-2">
                    <x-ui.field label="Mobile numbers (CSV)" for="csv" name="csv" required>
                        <x-ui.file-drop id="csv" model="csv" accept=".csv,.txt" hint="One number per line in the first column. A header line is fine; spaces and dashes are removed." />
                    </x-ui.field>
                    <x-ui.field label="Document" for="document" name="document" required>
                        <x-ui.file-drop id="document" model="document" :accept="'.'.implode(',.', BulkMessages::TYPES)" :hint="strtoupper(implode(', ', BulkMessages::TYPES)).', up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                    </x-ui.field>
                </div>
                @if ($preview !== null)
                    <x-ui.alert :tone="$preview['numbers'] === [] ? 'warning' : 'info'">
                        @if ($preview['numbers'] === [])
                            No valid mobile numbers in this file.
                        @else
                            @if ($preview['truncated'])
                                Only the first {{ number_format(\App\Services\Notification\NumberLists::MAX_LINES) }} lines are read.
                            @endif
                            {{ number_format(count($preview['numbers'])) }} {{ count($preview['numbers']) === 1 ? 'number' : 'numbers' }} will be queued{{ $preview['skipped'] ? ', '.$preview['skipped'].' '.($preview['skipped'] === 1 ? 'line' : 'lines').' left out (not a number'.($preview['bad'] ? ': '.implode(', ', $preview['bad']) : '').')' : '' }}.
                        @endif
                    </x-ui.alert>
                @endif
                <x-ui.field label="Message" for="description" name="description" hint="Optional caption under the document. Emoji are fine.">
                    <x-ui.textarea id="description" name="description" wire:model="description" rows="5" maxlength="1000" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button type="submit" icon="message" wire:loading.attr="disabled" wire:target="save,csv,document">Queue and start sending</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="How it is sent" icon="info">
                <ul class="space-y-2 text-sm text-ink-muted">
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />25 numbers at a time, each as its own WhatsApp document message, as in the old system.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Sending pauses while WhatsApp's own queue holds more than {{ BulkMessages::PAUSE_ABOVE }} messages, then carries on.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />It keeps going in the background, even when you close the page.</li>
                </ul>
            </x-ui.card>
            <x-ui.card title="Still sending" icon="chart">
                <p class="text-2xl font-semibold tabular-nums text-ink">{{ $sending }}</p>
                <p class="text-sm text-ink-muted">{{ $sending === 1 ? 'batch has' : 'batches have' }} numbers waiting. <a href="{{ route('notification.bulk.log') }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">See the log</a>.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
