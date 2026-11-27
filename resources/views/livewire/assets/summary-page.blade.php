@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Asset Management' => route('managements.show', '9'), 'Stock' => route('assets.index'), 'Summary' => null]"
                      title="Stock summary"
                      description="One academy's assets in stock, grouped by type. Cost is as last entered for each asset.">
        @if ($chosen)
            <x-ui.button variant="secondary" icon="file-text" :href="route('assets.summary.print', $chosen)" target="_blank">Print</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.card>
        <div class="flex flex-wrap items-end gap-4">
            <x-ui.field label="Academy" for="academy" name="academy" class="w-full sm:w-80">
                <x-ui.select id="academy" wire:model.live="academy" placeholder="Choose an academy" :options="$academies" />
            </x-ui.field>
            @if ($chosen)
                <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums text-ink">{{ $assetCount }}</span> {{ $assetCount === 1 ? 'asset' : 'assets' }} in {{ count($summary) }} {{ count($summary) === 1 ? 'type' : 'types' }}</p>
            @endif
        </div>
    </x-ui.card>

    @if ($chosen === null)
        <x-ui.empty-state icon="package" title="Choose an academy">Its stock appears here, grouped by asset type.</x-ui.empty-state>
    @elseif ($summary === [])
        <x-ui.empty-state icon="package" title="No stock">This academy has no asset in stock.</x-ui.empty-state>
    @else
        @foreach ($summary as $type => $group)
            <x-ui.table wire:key="type-{{ $loop->index }}">
                <x-slot:toolbar><h2 class="text-sm font-semibold text-ink">{{ $type }}</h2>
                    <span class="ml-auto text-xs text-ink-subtle">{{ count($group['rows']) }} {{ count($group['rows']) === 1 ? 'asset' : 'assets' }}</span></x-slot:toolbar>
                <thead><tr><th scope="col">Asset</th><th scope="col">Room</th><th scope="col" class="text-right">Quantity</th><th scope="col">Unit</th><th scope="col" class="text-right">Cost</th></tr></thead>
                <tbody>
                    @foreach ($group['rows'] as $r)
                        <tr>
                            <td class="font-medium">{{ $r['asset'] }}</td>
                            <td class="text-ink-muted">{{ $r['room'] ?: '—' }}</td>
                            <td class="text-right tabular-nums">{{ $n($r['quantity']) }}</td>
                            <td class="text-ink-muted">{{ $r['unit'] ?: '—' }}</td>
                            <td class="text-right tabular-nums text-ink-muted">{{ $r['cost'] !== '' ? $r['cost'] : 'NA' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <x-slot:footer><span class="text-sm font-semibold text-ink">Total quantity: {{ $n($group['quantity']) }}</span>
                    <span class="ml-2 text-xs text-ink-subtle">(added across units)</span></x-slot:footer>
            </x-ui.table>
        @endforeach
    @endif
</div>
