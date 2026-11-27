<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Asset Management' => route('managements.show', '9'), 'Stock' => null]" title="Asset stock"
                      description="Each academy's assets: quantity, room, cost and the last thing that happened to them.">
        <x-ui.button variant="secondary" icon="file-text" :href="route('assets.summary', array_filter(['academy' => $academy]))">Summary</x-ui.button>
        @if ($canExport)
            <x-ui.button variant="secondary" icon="arrow-up-right" :href="$stockCsv">Stock CSV</x-ui.button>
            <x-ui.button variant="secondary" icon="arrow-up-right" :href="$historyCsv">History CSV</x-ui.button>
        @endif
        @if ($canReceive)
            <x-ui.button variant="secondary" :href="route('assets.import')">Import CSV</x-ui.button>
            <x-ui.button variant="secondary" icon="package" :href="route('assets.receive')">Receive</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="package" :href="route('assets.create')">Add stock</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-56" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-44" wire:model.live="type" placeholder="Every type" :options="$types" aria-label="Asset type" />
            @if ($type)
                <x-ui.select class="w-full sm:w-48" wire:model.live="asset" placeholder="Every asset" :options="$assets" aria-label="Asset" />
            @endif
            <div class="w-full sm:w-48"><x-ui.input icon="search" type="search" placeholder="Room or quantity…" wire:model.live.debounce.300ms="keyword" aria-label="Room or quantity" /></div>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Academy</th>
                <th scope="col">Asset</th>
                <th scope="col">Room</th>
                <th scope="col" class="text-right">Quantity</th>
                <th scope="col" class="text-right">Cost</th>
                <th scope="col">Last action</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php($a = $about[$row->asset_inventory_id])
                <tr wire:key="stock-{{ $row->asset_inventory_id }}">
                    <td class="text-ink-muted">{{ $a['academy'] }}</td>
                    <td><a href="{{ route('assets.show', $row->asset_inventory_id) }}" class="font-medium text-ink hover:underline">{{ $a['asset'] }}</a>
                        <span class="block text-xs text-ink-subtle">{{ $a['type'] }}</span></td>
                    <td class="text-ink-muted">{{ $row->room ?: '—' }}</td>
                    <td class="text-right tabular-nums">{{ rtrim(rtrim(number_format((float) $row->quantity, 2), '0'), '.') }} <span class="text-xs text-ink-subtle">{{ $a['unit'] }}</span></td>
                    <td class="text-right tabular-nums text-ink-muted">{{ $row->cost !== '' && $row->cost !== null ? $row->cost : 'NA' }}</td>
                    <td class="whitespace-nowrap"><x-ui.badge :tone="$a['action'] === 'Scrap' ? 'danger' : ($a['action'] === 'Shifted' ? 'warning' : 'success')">{{ $a['action'] }}</x-ui.badge>
                        <span class="block text-xs tabular-nums text-ink-subtle">{{ $a['date'] }}</span></td>
                    <td class="w-px whitespace-nowrap text-right">
                        <x-ui.dropdown>
                            <x-ui.dropdown-item icon="eye" :href="route('assets.show', $row->asset_inventory_id)">Open and history</x-ui.dropdown-item>
                            @if ($canAdd)
                                <x-ui.dropdown-item icon="wrench" :href="route('assets.edit', $row->asset_inventory_id)">Edit</x-ui.dropdown-item>
                            @endif
                            @if ($canDelete)
                                <x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $row->asset_inventory_id }})">Delete</x-ui.dropdown-item>
                            @endif
                        </x-ui.dropdown>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="package" title="No stock found">{{ $academy || $type || $keyword !== '' ? 'Try another filter.' : 'Received stock appears here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDelete)
        <x-ui.confirm name="stock-delete" title="Delete this stock row?" confirm="Delete" tone="danger" wire:click="delete">
            @if ($pending)
                <strong class="text-ink">{{ $pending['asset'] }}</strong> at {{ $pending['academy'] }} is deleted with its first entry. Stock that has moved since is kept; use Scrap for it.
            @endif
        </x-ui.confirm>
    @endif
</div>
