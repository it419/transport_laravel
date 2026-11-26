<div class="space-y-5">
    <x-ui.page-header banner icon="file-text" :breadcrumbs="['Office' => null, 'Formats and Documents' => route('formats.index'), ($formatId ? 'Edit' : 'Add') => null]"
                      :title="$formatId ? 'Edit format' : 'Add format'"
                      description="Blank forms and standard documents staff open and print. Name it the way staff will look for it." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                <x-ui.field label="Format or document name" for="format_name" name="format_name" required>
                    <x-ui.input id="format_name" name="format_name" wire:model="format_name" maxlength="121" autocomplete="off" placeholder="e.g. Leave application form" />
                </x-ui.field>

                <x-ui.field label="Document" for="document" name="document" :required="$formatId === null">
                    <x-ui.file-drop id="document" model="document" :current="str_contains($currentFile, '.') ? $currentFile : null"
                                    :hint="'PDF, JPG, PNG, Word or Excel, up to '.(\App\Services\Formats\FormatDocuments::MAX_KB / 1024).' MB.'.($formatId ? ' Leave empty to keep the current file.' : '')" />
                </x-ui.field>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('formats.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">{{ $formatId ? 'Save changes' : 'Save format' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            @if ($formatId && $hasCurrentFile)
                <x-ui.card title="Current document" icon="file-text">
                    <p class="truncate text-sm text-ink">{{ $currentFile }}</p>
                    <x-ui.button class="mt-3" variant="secondary" size="sm" icon="external-link" :href="route('formats.document', $formatId)" target="_blank" rel="noopener">Open it</x-ui.button>
                </x-ui.card>
            @endif

            <x-ui.card title="Recently added" icon="folder">
                @if ($recent === [])
                    <p class="text-sm text-ink-subtle">No formats yet.</p>
                @else
                    <p class="mb-3 text-xs text-ink-subtle">Check the format is not already here under another name.</p>
                    <ul class="divide-y divide-line rounded-lg border border-line">
                        @foreach ($recent as $item)
                            @php($extension = strtoupper(pathinfo((string) $item->format_doc_document, PATHINFO_EXTENSION)))
                            <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                <span class="min-w-0">
                                    <span class="block truncate text-ink">{{ $item->format_name }}</span>
                                    <span class="text-xs tabular-nums text-ink-subtle">{{ \Illuminate\Support\Carbon::parse($item->added_date)->format('d-m-Y') }}</span>
                                </span>
                                @if (\App\Services\Formats\FormatDocuments::hasFile($item))
                                    <x-ui.badge :tone="$extension === 'PDF' ? 'danger' : 'info'">{{ $extension }}</x-ui.badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
