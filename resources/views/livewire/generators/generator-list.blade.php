<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Generator Management' => route('managements.show', '43'), 'Generators' => null]" title="Generators"
                      description="Generators of your academies with their make, rating and fuel.">
        <x-ui.button variant="secondary" icon="receipt" :href="route('generators.bills.index')">Bills</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="package" :href="route('generators.create')">Add generator</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-36" wire:model.live="kva" placeholder="Every kVA" :options="$kvas" aria-label="kVA" />
            <x-ui.select class="w-full sm:w-48" wire:model.live="maker" placeholder="Every manufacturer" :options="$makers" aria-label="Manufacturer" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="fuel" placeholder="Every fuel" :options="\App\Queries\Generators\GeneratorQuery::FUELS" aria-label="Fuel" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Engine no.</th>
                <th scope="col">Academy</th>
                <th scope="col">Make · kVA</th>
                <th scope="col">Type</th>
                <th scope="col">Fuel</th>
                <th scope="col" class="text-right">Average</th>
                <th scope="col">Purchased</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $g)
                @php($a = $about[$g->id])
                <tr wire:key="gen-{{ $g->id }}">
                    <td class="font-medium">
                        @if ($canView)<a href="{{ route('generators.show', $g->id) }}" class="hover:underline">{{ $g->engine_no }}</a>@else{{ $g->engine_no }}@endif
                    </td>
                    <td class="text-ink-muted">{{ $a['academy'] }}<span class="block text-xs text-ink-subtle">{{ $a['zone'] }}</span></td>
                    <td>{{ $a['manufacturer'] }} <span class="text-ink-subtle">· {{ $a['kva'] }} kVA</span></td>
                    <td class="text-ink-muted">{{ $g->generator_type }}<span class="block text-xs text-ink-subtle">{{ $g->cooling_type }}, {{ $g->no_of_cylinders }} cylinders, {{ $g->base_type }}</span></td>
                    <td>{{ $g->fuel_type }}</td>
                    <td class="text-right tabular-nums">{{ $g->average }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $g->purchase_date && ! str_starts_with((string) $g->purchase_date, '0000') ? \Illuminate\Support\Carbon::parse($g->purchase_date)->format('d-m-Y') : '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canView || $canEdit || $canDelete)
                            <x-ui.dropdown>
                                @if ($canView)<x-ui.dropdown-item icon="eye" :href="route('generators.show', $g->id)">Open</x-ui.dropdown-item>@endif
                                @if ($canEdit)<x-ui.dropdown-item icon="wrench" :href="route('generators.edit', $g->id)">Edit</x-ui.dropdown-item>@endif
                                @if ($canDelete)<x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $g->id }})">Delete</x-ui.dropdown-item>@endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="package" title="No generators found">{{ $kva || $maker || $fuel !== '' ? 'Try another filter.' : 'Generators you add appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDelete)
        <x-ui.confirm name="generator-delete" title="Delete this generator?" confirm="Delete" tone="danger" wire:click="delete">
            @if ($pending)<strong class="text-ink">{{ $pending->engine_no }}</strong> is removed from the lists, as in the old system; its bills are kept.@endif
        </x-ui.confirm>
    @endif
</div>
