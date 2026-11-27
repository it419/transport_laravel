@php($isAsset = $kind === 'asset')
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Asset Management' => route('managements.show', '9'), $meta['plural'] => null]" :title="$meta['plural']"
                      :description="$isAsset ? 'Assets an academy can hold in stock, with their type and unit.' : ($kind === 'type' ? 'Groups assets (furniture, sports, electrical…).' : 'How an asset is counted (pieces, kilograms…).')">
        @if ($canExport)
            <x-ui.button variant="secondary" icon="arrow-up-right" :href="$export">Export CSV</x-ui.button>
        @endif
        @if ($canEdit)
            <x-ui.button icon="package" :href="\App\Livewire\Assets\Kinds::route($kind, 'create')">Add {{ strtolower($meta['label']) }}</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" :placeholder="'Search '.strtolower($meta['plural']).'…'" wire:model.live.debounce.300ms="search" :aria-label="'Search '.strtolower($meta['plural'])" /></div>
            @if ($isAsset)
                <x-ui.select class="w-full sm:w-48" wire:model.live="typeId" placeholder="All types" :options="$types" aria-label="Asset type" />
                <x-ui.select class="w-full sm:w-40" wire:model.live="unitId" placeholder="All units" :options="$units" aria-label="Unit" />
            @endif
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                @if ($isAsset)
                    <th scope="col">Type</th>
                    <th scope="col">Unit</th>
                @endif
                <th scope="col">Name</th>
                <th scope="col">Status</th>
                <th scope="col">{{ $isAsset ? 'Updated' : 'Added' }}</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="{{ $kind }}-{{ $row->{$key} }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    @if ($isAsset)
                        <td class="text-ink-muted">{{ $types[$row->asset_type_id] ?? 'NA' }}</td>
                        <td class="text-ink-muted">{{ $units[$row->asset_unit_id] ?? 'NA' }}</td>
                    @endif
                    <td class="font-medium">{{ $row->{$nameColumn} }}</td>
                    <td>
                        @if ((int) $row->status === 1)
                            <x-ui.badge tone="success" dot>Active</x-ui.badge>
                        @else
                            <x-ui.badge tone="neutral" dot>Inactive</x-ui.badge>
                        @endif
                    </td>
                    @php($when = $isAsset ? $row->updated_date : $row->added_date)
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $when && ! str_starts_with((string) $when, '0000') ? \Illuminate\Support\Carbon::parse($when)->format('d-m-Y') : '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canEdit || $canDelete)
                            <x-ui.dropdown>
                                @if ($canEdit)
                                    <x-ui.dropdown-item icon="wrench" :href="\App\Livewire\Assets\Kinds::route($kind, 'edit', [$row->{$key}])">Edit</x-ui.dropdown-item>
                                    <x-ui.dropdown-item :icon="(int) $row->status === 1 ? 'x-circle' : 'check-circle'" wire:click="confirmToggle({{ $row->{$key} }})">{{ (int) $row->status === 1 ? 'Deactivate' : 'Activate' }}</x-ui.dropdown-item>
                                @endif
                                @if ($canDelete)
                                    <x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $row->{$key} }})">Delete</x-ui.dropdown-item>
                                @endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $isAsset ? 7 : 5 }}"><x-ui.empty-state icon="package" :title="'No '.strtolower($meta['plural']).' found'">{{ $search !== '' || $typeId || $unitId ? 'Try another search or filter.' : 'Added '.strtolower($meta['plural']).' appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canEdit)
        @php($deactivating = $pending && $pendingActivate === false)
        <x-ui.confirm name="catalog-toggle" :title="($deactivating ? 'Deactivate ' : 'Activate ').strtolower($meta['label']).'?'" :confirm="$deactivating ? 'Deactivate' : 'Activate'" :tone="$deactivating ? 'danger' : 'primary'" wire:click="toggle">
            @if ($pending)
                <strong class="text-ink">{{ $pending->{$nameColumn} }}</strong>
                {{ $deactivating ? 'is no longer offered for new stock or assets. Stock that has it keeps it.' : 'is offered again.' }}
            @endif
        </x-ui.confirm>
    @endif
    @if ($canDelete)
        <x-ui.modal name="catalog-delete" :title="'Delete '.strtolower($meta['label']).'?'" width="max-w-md">
            @if ($blockedReason)
                <x-ui.alert tone="warning">{{ $blockedReason }}</x-ui.alert>
            @elseif ($pending)
                <p class="text-sm text-ink-muted"><strong class="text-ink">{{ $pending->{$nameColumn} }}</strong> is not used anywhere and will be deleted for good, here and in the old system.</p>
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'catalog-delete')">{{ $blockedReason ? 'Close' : 'Cancel' }}</x-ui.button>
                @if (! $blockedReason && $pending)
                    <x-ui.button variant="danger" wire:click="delete" x-on:click="$dispatch('close-modal', 'catalog-delete')">Delete</x-ui.button>
                @endif
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
