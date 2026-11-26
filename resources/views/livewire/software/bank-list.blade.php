<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Software Management' => route('managements.show', '46'), 'Banks' => null]" title="Banks"
                      description="Banks offered wherever a bank is chosen, by name A to Z.">
        @if ($canAdd)
            <x-ui.button icon="building" :href="route('software.banks.create')">Add bank</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search banks…" wire:model.live.debounce.300ms="search" aria-label="Search banks" /></div>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Bank</th>
                <th scope="col">Alias name</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="bank-{{ $row->id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="font-medium">{{ $row->bank_name }}</td>
                    <td class="text-ink-muted">{{ $row->bank_alias_name }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->created_date)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canEdit)
                            <x-ui.button variant="ghost" size="sm" icon="wrench" :href="route('software.banks.edit', $row->id)">Edit</x-ui.button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-ui.empty-state icon="building" title="No banks found">{{ $search !== '' ? 'Try another search.' : 'Added banks appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
