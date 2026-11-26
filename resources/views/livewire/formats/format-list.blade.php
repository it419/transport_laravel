<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Formats and Documents' => null]" title="Formats and documents"
                      description="Blank forms and standard documents staff can open and print.">
        @if ($canAdd)
            <x-ui.button icon="file-text" :href="route('formats.create')">Add format</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-72"><x-ui.input icon="search" type="search" placeholder="Search formats…" wire:model.live.debounce.300ms="search" aria-label="Search formats" /></div>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Name</th>
                <th scope="col">Document</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php($extension = strtoupper(pathinfo((string) $row->format_doc_document, PATHINFO_EXTENSION)))
                <tr wire:key="format-{{ $row->format_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="font-medium">
                        @if ($canView)
                            <a href="{{ route('formats.show', $row->format_id) }}" class="hover:underline">{{ $row->format_name }}</a>
                        @else
                            {{ $row->format_name }}
                        @endif
                    </td>
                    <td>
                        @if (\App\Services\Formats\FormatDocuments::hasFile($row))
                            <span class="inline-flex items-center gap-2 text-ink-muted">
                                <x-ui.badge :tone="$extension === 'PDF' ? 'danger' : 'info'">{{ $extension ?: 'FILE' }}</x-ui.badge>
                                <span class="tabular-nums text-xs">{{ $row->format_doc_document }}</span>
                            </span>
                        @else
                            <span class="text-ink-subtle">No file</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canView || $canEdit || $canDeactivate)
                            <x-ui.dropdown>
                                @if ($canView)<x-ui.dropdown-item icon="eye" :href="route('formats.show', $row->format_id)">View</x-ui.dropdown-item>@endif
                                @if ($canEdit)<x-ui.dropdown-item icon="wrench" :href="route('formats.edit', $row->format_id)">Edit</x-ui.dropdown-item>@endif
                                @if ($canDeactivate)<x-ui.dropdown-item icon="x-circle" danger wire:click="confirmDeactivate({{ $row->format_id }})">Remove</x-ui.dropdown-item>@endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-ui.empty-state icon="folder" title="No formats found">{{ $search !== '' ? 'Try another search.' : 'Formats added here appear in this list.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDeactivate)
        <x-ui.confirm name="deactivate-format" title="Remove this format?" confirm="Remove" wire:click="deactivate">
            It disappears from the list here and in the old system. The file itself is kept.
        </x-ui.confirm>
    @endif
</div>
