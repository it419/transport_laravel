<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), $meta['plural'] => null]" :title="$meta['plural']"
                      :description="'Offered when a battery is added or changed. A deactivated '.strtolower($meta['label']).' stays on the batteries that have it.'">
        @if ($canAdd)
            <x-ui.button icon="zap" :href="\App\Livewire\Battery\Kinds::route($kind, 'create')">Add {{ strtolower($meta['label']) }}</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" :placeholder="'Search '.strtolower($meta['plural']).'…'" wire:model.live.debounce.300ms="search" :aria-label="'Search '.strtolower($meta['plural'])" /></div>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Name</th>
                <th scope="col" class="text-right">Active batteries</th>
                <th scope="col">Status</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="{{ $kind }}-{{ $row->id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="font-medium">{{ $row->name }}</td>
                    <td class="text-right tabular-nums text-ink-muted">{{ number_format((int) $row->batteries) }}</td>
                    <td>
                        @if ((int) $row->status === 1)
                            <x-ui.badge tone="success" dot>Active</x-ui.badge>
                        @else
                            <x-ui.badge tone="neutral" dot>Inactive</x-ui.badge>
                        @endif
                    </td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canAdd || $canEdit)
                            <x-ui.dropdown>
                                @if ($canEdit)<x-ui.dropdown-item icon="wrench" :href="\App\Livewire\Battery\Kinds::route($kind, 'edit', [$row->id])">Rename</x-ui.dropdown-item>@endif
                                @if ($canAdd)<x-ui.dropdown-item :icon="(int) $row->status === 1 ? 'x-circle' : 'check-circle'" wire:click="confirmToggle({{ $row->id }})">{{ (int) $row->status === 1 ? 'Deactivate' : 'Activate' }}</x-ui.dropdown-item>@endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="zap" :title="'No '.strtolower($meta['plural']).' found'">{{ $search !== '' ? 'Try another search.' : 'Added '.strtolower($meta['plural']).' appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canAdd)
        @php($deactivating = $pending && $pendingActivate === false)
        <x-ui.confirm name="battery-catalog-toggle" :title="($deactivating ? 'Deactivate ' : 'Activate ').strtolower($meta['label']).'?'" :confirm="$deactivating ? 'Deactivate' : 'Activate'"
                      :tone="$deactivating ? 'danger' : 'primary'" wire:click="toggle">
            @if ($pending)
                <strong class="text-ink">{{ $pending->name }}</strong>
                {{ $deactivating ? 'is no longer offered for new or changed batteries. Batteries that have it keep it.' : 'is offered again.' }}
            @endif
        </x-ui.confirm>
    @endif
</div>
