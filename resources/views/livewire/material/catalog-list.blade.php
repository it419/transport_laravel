@php($isMaterial = $kind === 'material')
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Material Management' => null, $meta['plural'] => null]" :title="$meta['plural']"
                      :description="$isMaterial ? 'Materials used on generator and trust-vehicle bills, with their type and unit.' : 'Used to describe materials on bills.'">
        @if ($canManage)
            <x-ui.button icon="package" :href="\App\Livewire\Material\Kinds::route($kind, 'create')">Add {{ strtolower($meta['label']) }}</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" :placeholder="'Search '.strtolower($meta['plural']).'…'" wire:model.live.debounce.300ms="search" :aria-label="'Search '.strtolower($meta['plural'])" /></div>
            @if ($isMaterial)
                <x-ui.select class="w-full sm:w-48" wire:model.live="typeId" placeholder="All types" :options="$types" aria-label="Material type" />
                <x-ui.select class="w-full sm:w-40" wire:model.live="unitId" placeholder="All units" :options="$units" aria-label="Material unit" />
            @endif
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Name</th>
                @if ($isMaterial)
                    <th scope="col">Type</th>
                    <th scope="col">Unit</th>
                @endif
                <th scope="col">Status</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="{{ $kind }}-{{ $row->{$key} }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="font-medium">{{ $row->{$nameColumn} }}</td>
                    @if ($isMaterial)
                        <td class="text-ink-muted">{{ $row->type_name ?? 'NA' }}</td>
                        <td class="text-ink-muted">{{ $row->unit_name ?? 'NA' }}</td>
                    @endif
                    <td>
                        @if ((int) $row->status === 1)
                            <x-ui.badge tone="success" dot>Active</x-ui.badge>
                        @else
                            <x-ui.badge tone="neutral" dot>Inactive</x-ui.badge>
                        @endif
                    </td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canManage)
                            <x-ui.dropdown>
                                <x-ui.dropdown-item icon="wrench" :href="\App\Livewire\Material\Kinds::route($kind, 'edit', [$row->{$key}])">Edit</x-ui.dropdown-item>
                                <x-ui.dropdown-item :icon="(int) $row->status === 1 ? 'x-circle' : 'check-circle'" wire:click="confirmToggle({{ $row->{$key} }})">{{ (int) $row->status === 1 ? 'Deactivate' : 'Activate' }}</x-ui.dropdown-item>
                                <x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $row->{$key} }})">Delete</x-ui.dropdown-item>
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $isMaterial ? 7 : 5 }}"><x-ui.empty-state icon="package" :title="'No '.strtolower($meta['plural']).' found'">{{ $search !== '' || $typeId || $unitId ? 'Try another search or filter.' : 'Added '.strtolower($meta['plural']).' appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canManage)
        @php($active = $pending && $pendingActivate === false)
        <x-ui.confirm name="catalog-toggle" :title="($active ? 'Deactivate ' : 'Activate ').strtolower($meta['label']).'?'" :confirm="$active ? 'Deactivate' : 'Activate'" :tone="$active ? 'danger' : 'primary'" wire:click="toggle">
            @if ($pending)
                <strong class="text-ink">{{ $pending->{$nameColumn} }}</strong>
                {{ $active ? match ($kind) {
                    'material' => 'will no longer be offered on new bills. Bills that already use it keep it.',
                    'unit' => 'will no longer be offered for new materials or on new bill lines. Existing ones keep it.',
                    default => 'will no longer be offered for new materials, and the old system stops offering its materials on new trust-vehicle bills. Existing ones keep it.',
                } : 'will be offered again.' }}
            @endif
        </x-ui.confirm>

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
