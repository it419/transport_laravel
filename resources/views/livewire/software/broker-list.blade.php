<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Software Management' => route('managements.show', '46'), 'Brokers' => null]" title="Brokers"
                      description="Insurance brokers in use, newest first.">
        @if ($canAdd)
            <x-ui.button icon="briefcase" :href="route('software.brokers.create')">Add broker</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search brokers…" wire:model.live.debounce.300ms="search" aria-label="Search brokers" /></div>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Broker</th>
                <th scope="col">Mobile</th>
                <th scope="col">Email</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php($mobile = \App\Services\Software\BrokerCatalog::displayMobile($row->real_mobile, $row->mobile_number))
                <tr wire:key="broker-{{ $row->broker_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="font-medium">{{ $row->name }}</td>
                    <td class="tabular-nums">
                        @if ($mobile)
                            {{ $mobile }}
                        @else
                            <span class="text-ink-subtle" title="The old system could not store this number. Edit the broker to enter it again.">—</span>
                        @endif
                    </td>
                    <td class="text-ink-muted">{{ $row->email }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canEdit || $canDeactivate)
                            <x-ui.dropdown>
                                @if ($canEdit)
                                    <x-ui.dropdown-item icon="wrench" :href="route('software.brokers.edit', $row->broker_id)">Edit</x-ui.dropdown-item>
                                @endif
                                @if ($canDeactivate)
                                    <x-ui.dropdown-item icon="x-circle" danger wire:click="confirmDeactivate({{ $row->broker_id }})">Deactivate</x-ui.dropdown-item>
                                @endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="briefcase" title="No brokers found">{{ $search !== '' ? 'Try another search.' : 'Added brokers appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDeactivate)
        <x-ui.confirm name="broker-deactivate" title="Deactivate broker?" confirm="Deactivate" tone="danger" wire:click="deactivate">
            @if ($pending)
                <strong class="text-ink">{{ $pending->name }}</strong> will leave this list and no longer be offered, here and in the old system.
            @endif
        </x-ui.confirm>
    @endif
</div>
