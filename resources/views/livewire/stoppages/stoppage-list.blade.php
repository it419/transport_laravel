<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes' => null, 'Route Management' => route('managements.show', '24'), 'Stoppages' => null]"
                      title="Stoppages"
                      description="The stops of your academies with their village, block, district and state, the place on the map and the distance from the academy.">
        @if ($canAssigned)
            <x-ui.button variant="secondary" icon="route" :href="route('stoppages.assigned')">Routes</x-ui.button>
        @endif
        @if ($canAssign)
            <x-ui.button variant="secondary" icon="bus" :href="route('stoppages.assign')">Assign</x-ui.button>
        @endif
        <x-ui.button variant="secondary" icon="file-text" :href="route('stoppages.export', $exportQuery)">CSV</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="map-pin" :href="route('stoppages.create')">Add stoppage</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-52"><x-ui.input icon="search" type="search" placeholder="Stoppage name…" wire:model.live.debounce.300ms="search" aria-label="Search stoppage name" /></div>
            @if (count($academies) > 1)
                <x-ui.select class="w-full sm:w-44" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            @endif
            <x-ui.select class="w-full sm:w-36" wire:model.live="stateId" placeholder="Every state" :options="$states" aria-label="State" />
            <x-ui.select class="w-full sm:w-40" wire:model.live="districtId" :placeholder="$stateId ? 'Every district' : 'District'" :options="$districts" aria-label="District" />
            <x-ui.select class="w-full sm:w-40" wire:model.live="blockId" :placeholder="$districtId ? 'Every block' : 'Block'" :options="$blocks" aria-label="Block" />
            <x-ui.select class="w-full sm:w-40" wire:model.live="villageId" :placeholder="$blockId ? 'Every village' : 'Village'" :options="$villages" aria-label="Village" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Stoppage</th>
                <th scope="col">Academy</th>
                <th scope="col">Village · block</th>
                <th scope="col">Lat / long</th>
                <th scope="col" class="text-right">From academy</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $s)
                <tr wire:key="stoppage-{{ $s->stoppage_id }}">
                    <td class="font-medium">{{ $s->stoppage_name ?: 'No name' }}<span class="block text-xs tabular-nums text-ink-subtle">Added {{ \Illuminate\Support\Carbon::parse($s->added_date)->format('d-m-Y') }}</span></td>
                    <td class="text-ink-muted">{{ $s->academy ?? 'NA' }}</td>
                    <td class="text-ink-muted">{{ $s->village_name ?? 'NA' }}<span class="block text-xs text-ink-subtle">{{ collect([$s->block_name, $s->district_name, $s->state_name])->filter()->implode(' · ') }}</span></td>
                    <td class="tabular-nums text-ink-muted">{{ $s->latitude }}/{{ $s->longitude }}</td>
                    <td class="text-right tabular-nums">{{ $s->distance_from_academy !== '' ? $s->distance_from_academy.' km' : '—' }}</td>
                    <td><x-ui.badge :tone="(int) $s->status === 1 ? 'success' : 'neutral'" dot>{{ (int) $s->status === 1 ? 'On' : 'Off' }}</x-ui.badge></td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canEdit)
                            <x-ui.dropdown>
                                <x-ui.dropdown-item icon="wrench" :href="route('stoppages.edit', $s->stoppage_id)">Edit</x-ui.dropdown-item>
                                <x-ui.dropdown-item :icon="(int) $s->status === 1 ? 'x-circle' : 'check'" wire:click="toggle({{ $s->stoppage_id }})">{{ (int) $s->status === 1 ? 'Switch off' : 'Switch on' }}</x-ui.dropdown-item>
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="map-pin" title="No stoppages found">{{ $academy || $stateId || trim($search) !== '' ? 'Try another search or filter.' : 'Stoppages of your academies appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
