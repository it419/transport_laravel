<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes' => null, 'Route Management' => route('managements.show', '24'), $k['plural'] => null]"
                      :title="$k['plural']"
                      :description="$kind === 'state' ? 'The states stoppages are placed in. Places are shared by every academy.' : $k['plural'].' with the places they belong to. Places are shared by every academy.'">
        @if ($canImport)
            <x-ui.button variant="secondary" icon="upload" :href="route('places.import')">Import CSV</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="map-pin" :href="route('places.create', $kind)">Add {{ strtolower($k['label']) }}</x-ui.button>
        @endif
    </x-ui.page-header>

    <nav class="flex flex-wrap gap-2" aria-label="Places">
        @foreach (\App\Services\Stoppages\Places::KINDS as $key => $other)
            <x-ui.button size="sm" :variant="$key === $kind ? 'primary' : 'secondary'" :href="route('places.index', $key)">{{ $other['plural'] }}</x-ui.button>
        @endforeach
    </nav>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Name or code…" wire:model.live.debounce.300ms="search" aria-label="Search name or code" /></div>
            @if (in_array('state_id', $levels, true))
                <x-ui.select class="w-full sm:w-44" wire:model.live="stateId" placeholder="Every state" :options="$states" aria-label="State" />
            @endif
            @if (in_array('district_id', $levels, true))
                <x-ui.select class="w-full sm:w-48" wire:model.live="districtId" :placeholder="$stateId ? 'Every district' : 'Choose the state first'" :options="$districts" aria-label="District" />
            @endif
            @if (in_array('block_id', $levels, true))
                <x-ui.select class="w-full sm:w-48" wire:model.live="blockId" :placeholder="$districtId ? 'Every block' : 'Choose the district first'" :options="$blocks" aria-label="Block" />
            @endif
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">{{ $k['label'] }}</th>
                <th scope="col">Code</th>
                @if ($levels !== [])<th scope="col">In</th>@endif
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @if ($rows === null)
                <tr><td colspan="5"><x-ui.empty-state icon="map-pin" title="Choose a block or type a name">There are about 68,000 villages: choose the state, district and block, or search by name or code.</x-ui.empty-state></td></tr>
            @else
                @forelse ($rows as $r)
                    <tr wire:key="place-{{ $kind }}-{{ $r->id }}">
                        <td class="font-medium">{{ $r->name ?: 'No name' }}</td>
                        <td class="tabular-nums text-ink-muted">{{ $r->code ?: '—' }}</td>
                        @if ($levels !== [])
                            <td class="text-ink-muted">{{ collect([$r->block_name ?? null, $r->district_name ?? null, $r->state_name ?? null])->filter()->implode(' · ') ?: 'NA' }}</td>
                        @endif
                        <td><x-ui.badge :tone="(int) $r->status === 1 ? 'success' : 'neutral'" dot>{{ (int) $r->status === 1 ? 'On' : 'Off' }}</x-ui.badge></td>
                        <td class="w-px whitespace-nowrap text-right">
                            @if ($canEdit)
                                <x-ui.dropdown>
                                    <x-ui.dropdown-item icon="wrench" :href="route('places.edit', [$kind, $r->id])">Edit</x-ui.dropdown-item>
                                    <x-ui.dropdown-item :icon="(int) $r->status === 1 ? 'x-circle' : 'check'" wire:click="confirmToggle({{ $r->id }})">{{ (int) $r->status === 1 ? 'Switch off' : 'Switch on' }}</x-ui.dropdown-item>
                                </x-ui.dropdown>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty-state icon="map-pin" :title="'No '.strtolower($k['plural']).' found'">Try another search or filter.</x-ui.empty-state></td></tr>
                @endforelse
            @endif
        </tbody>
        @if ($rows !== null)
            <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
        @endif
    </x-ui.table>

    @if ($canEdit)
        <x-ui.confirm name="place-toggle" :title="$pending && (int) $pending->status === 1 ? 'Switch this '.strtolower($k['label']).' off?' : 'Switch this '.strtolower($k['label']).' on?'"
                      :confirm="$pending && (int) $pending->status === 1 ? 'Switch off' : 'Switch on'" wire:click="toggle">
            @if ($pending)
                <strong class="text-ink">{{ $pending->{$k['name']} }}</strong>
                {{ (int) $pending->status === 1 ? 'is no longer offered in the forms. Places and stoppages already in it keep it.' : 'is offered in the forms again.' }}
            @endif
        </x-ui.confirm>
    @endif
</div>
