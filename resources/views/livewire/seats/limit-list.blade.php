@php($area = \App\Livewire\Seats\SeatAccess::area($kind))
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="[$area => null, 'Seat Control' => route('managements.show', (string) $k['group']), $k['plural'] => null]" :title="$k['plural']"
                      :description="'The most '.$k['what'].($kind === 'vehicle' ? ' and seats' : '').' each academy may have. Nothing stops an academy going over; the counts page shows who is.'">
        @if ($canMaximums)
            <x-ui.button variant="secondary" :href="route('seats.maximums')">Per vehicle</x-ui.button>
        @endif
        @if ($canCount)
            <x-ui.button variant="secondary" icon="chart" :href="route('seats.'.$kind.'.counts')">Counts</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="package" :href="route('seats.'.$kind.'.create')">Add limit</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-64" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Academy</th>
                <th scope="col">Zone</th>
                @foreach ($k['fields'] as $label)
                    <th scope="col" class="text-right">Most {{ strtolower($label) }}</th>
                @endforeach
                <th scope="col">Approval</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $r)
                @php($id = (int) $r->{$k['key']})
                <tr wire:key="limit-{{ $id }}">
                    <td class="font-medium">{{ $about[$id]['academy'] }}</td>
                    <td class="text-ink-muted">{{ $about[$id]['zone'] }}</td>
                    @foreach (array_keys($k['fields']) as $field)
                        <td class="text-right tabular-nums">{{ number_format((int) $r->{$field}) }}</td>
                    @endforeach
                    <td>
                        @if ((int) $r->approve === 1)
                            <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                        @else
                            <x-ui.badge tone="neutral" dot>Not approved</x-ui.badge>
                        @endif
                    </td>
                    <td class="w-px whitespace-nowrap text-right">
                        @php($mayChange = $canEdit && ($isAdmin || (int) $r->approve !== 1)) {{-- M2: an approved limit is the admins' --}}
                        @if ($mayChange || $isAdmin)
                            <x-ui.dropdown>
                                @if ($mayChange)
                                    <x-ui.dropdown-item icon="wrench" :href="route('seats.'.$kind.'.edit', $id)">Edit</x-ui.dropdown-item>
                                @endif
                                @if ($isAdmin)
                                    <x-ui.dropdown-item :icon="(int) $r->approve === 1 ? 'x-circle' : 'check-circle'" wire:click="confirmApprove({{ $id }})">{{ (int) $r->approve === 1 ? 'Un-approve' : 'Approve' }}</x-ui.dropdown-item>
                                @endif
                                @if ($mayChange)
                                    <x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $id }})">Delete</x-ui.dropdown-item>
                                @endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($k['fields']) + 4 }}"><x-ui.empty-state icon="package" title="No limits">{{ $academy ? 'This academy has no limit yet.' : 'Limits you add appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($isAdmin)
        <x-ui.confirm name="limit-approve" :title="$pending && (int) $pending->approve === 1 ? 'Take back the approval?' : 'Approve this limit?'" :confirm="$pending && (int) $pending->approve === 1 ? 'Un-approve' : 'Approve'" tone="primary" wire:click="toggleApprove">
            @if ($pending)The limit of <strong class="text-ink">{{ $pendingName }}</strong> is marked {{ (int) $pending->approve === 1 ? 'not approved' : 'approved' }}.@endif
        </x-ui.confirm>
    @endif
    @if ($canEdit)
        <x-ui.confirm name="limit-delete" title="Delete this limit?" confirm="Delete" tone="danger" wire:click="delete">
            @if ($pending)<strong class="text-ink">{{ $pendingName }}</strong> no longer has a limit for {{ $k['what'] }}.@endif
        </x-ui.confirm>
    @endif
</div>
