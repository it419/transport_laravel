<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Driver Management' => route('managements.show', '1'), 'Drivers' => route('driver.index'), 'Assigned flags' => null]"
                      title="Assigned flags"
                      description="Active drivers and conductors marked as assigned while no contract vehicle has them. Such a flag keeps them out of the assign lists; clear it to offer them again. Admins only." />

    <x-ui.with-aside>
        <x-ui.table>
            <x-slot:toolbar><h2 class="text-sm font-semibold text-ink">Marked assigned, on no vehicle</h2><span class="ml-auto text-xs text-ink-subtle">{{ count($people) }}</span></x-slot:toolbar>
            <thead><tr><th scope="col">Name</th><th scope="col">Kind</th><th scope="col">Academy</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($people as $p)
                    <tr wire:key="flag-{{ $p->type }}-{{ $p->id }}">
                        <td class="font-medium">{{ $p->name ?: 'No name' }}<span class="block text-xs tabular-nums text-ink-subtle">{{ $p->detail }}</span></td>
                        <td class="text-ink-muted">{{ ucfirst($p->type) }}</td>
                        <td class="text-ink-muted">{{ $p->academy ?? 'NA' }}</td>
                        <td class="w-px whitespace-nowrap text-right"><x-ui.button size="sm" variant="secondary" wire:click="confirmClear('{{ $p->type }}', {{ $p->id }})">Clear flag</x-ui.button></td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-ui.empty-state icon="check-circle" title="No stale flags">Everyone marked assigned is on a contract vehicle.</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-slot:aside>
            <x-ui.card title="Recent fixes" icon="clipboard">
                @forelse ($fixes as $f)
                    <p class="border-b border-line py-2 text-sm last:border-0"><span class="text-ink">{{ ucfirst($f->record_table) }} #{{ $f->record_id }}</span>
                        <span class="block text-xs text-ink-subtle">cleared by {{ $f->by_name ?: 'staff '.$f->created_by }}, {{ \Illuminate\Support\Carbon::parse($f->created_at)->format('d-m-Y H:i') }}</span></p>
                @empty
                    <p class="text-sm text-ink-muted">Nothing changed here yet.</p>
                @endforelse
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.confirm name="flag-clear" title="Clear the assigned flag?" confirm="Clear flag" wire:click="clear">
        @if ($pending)<strong class="text-ink">{{ $pending->name }}</strong> is marked as on no vehicle and can be assigned again. The change is recorded.@endif
    </x-ui.confirm>
</div>
