<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Driver Management' => route('managements.show', '1'), 'Drivers' => route('driver.index'), 'Settle fuel transactions' => null]"
                      title="Settle fuel transactions"
                      description="Fuel card transactions by vehicle number: mark one settled, or not settled again. Each change is recorded. Admins only." />

    <x-ui.with-aside>
        <x-ui.table>
            <x-slot:toolbar>
                <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Vehicle number…" wire:model.live.debounce.300ms="search" aria-label="Search vehicle number" /></div>
                <x-ui.select class="w-full sm:w-56" wire:model.live="source" :options="\App\Livewire\Driver\SettleTransactions::SOURCES" aria-label="Transactions" />
                <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
            </x-slot:toolbar>
            <thead><tr><th scope="col">#</th><th scope="col">Vehicle</th><th scope="col">Date</th><th scope="col">Type</th><th scope="col">Settled</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody wire:loading.class="opacity-60">
                @forelse ($rows as $t)
                    @php($settled = (string) $t->is_settled === '1')
                    <tr wire:key="tx-{{ $table }}-{{ $t->id }}">
                        <td class="tabular-nums text-ink-subtle">{{ $t->id }}</td>
                        <td class="font-medium">{{ $t->vehicle_no ?: '—' }}</td>
                        <td class="tabular-nums text-ink-muted">{{ $t->txn_date ?: '—' }}</td>
                        <td class="text-ink-muted">{{ $t->txn_type ?: '—' }}</td>
                        <td><x-ui.badge :tone="$settled ? 'success' : 'warning'" dot>{{ $settled ? 'Settled' : 'Not settled' }}</x-ui.badge></td>
                        <td class="w-px whitespace-nowrap text-right">
                            <x-ui.button size="sm" variant="secondary" wire:click="toggle('{{ $table }}', {{ $t->id }}, {{ $settled ? 'false' : 'true' }})" wire:loading.attr="disabled" wire:target="toggle">{{ $settled ? 'Mark not settled' : 'Mark settled' }}</x-ui.button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="fuel" title="No transactions found">{{ trim($search) !== '' ? 'Try another vehicle number.' : 'Fuel card transactions appear here.' }}</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
            <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
        </x-ui.table>
        <x-slot:aside>
            <x-ui.card title="Recent changes" icon="clipboard">
                @forelse ($fixes as $f)
                    <p class="border-b border-line py-2 text-sm last:border-0"><span class="text-ink">#{{ $f->record_id }} {{ $f->new_value === '1' ? 'settled' : 'not settled' }}</span>
                        <span class="block text-xs text-ink-subtle">{{ \App\Livewire\Driver\SettleTransactions::SOURCES[$f->record_table] ?? $f->record_table }} · {{ $f->by_name ?: 'staff '.$f->created_by }}, {{ \Illuminate\Support\Carbon::parse($f->created_at)->format('d-m-Y H:i') }}</span></p>
                @empty
                    <p class="text-sm text-ink-muted">Nothing changed here yet.</p>
                @endforelse
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
