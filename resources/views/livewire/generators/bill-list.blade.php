<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Generator Management' => route('managements.show', '43'), 'Bills' => null]" title="Generator bills"
                      description="Bills for generator work of your academies, newest first, with their two approvals.">
        <x-ui.button variant="secondary" :href="route('generators.index')">Generators</x-ui.button>
        @if ($canExport)
            <x-ui.button variant="secondary" icon="file-text" :href="$report" target="_blank">Report</x-ui.button>
            <x-ui.button variant="secondary" icon="arrow-up-right" :href="$csv">Export CSV</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="receipt" :href="route('generators.bills.create')">Add bill</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-28" wire:model.live="year" placeholder="Year" :options="$years" aria-label="Year" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="month" placeholder="Month" :options="$months" aria-label="Month" />
            <x-ui.select class="w-full sm:w-52" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-56" wire:model.live="approval" placeholder="Any approval" :options="\App\Queries\Generators\GeneratorQuery::APPROVALS" aria-label="Approval" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Bill</th>
                <th scope="col">Academy</th>
                <th scope="col">Generator</th>
                <th scope="col">Work</th>
                <th scope="col" class="text-right">Amount</th>
                <th scope="col">Approval</th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $b)
                @php($a = $about[$b->id])
                <tr wire:key="bill-{{ $b->id }}">
                    <td>@if ($canView)<a href="{{ route('generators.bills.show', $b->id) }}" class="font-medium hover:underline">{{ $b->bill_number }}</a>@else<span class="font-medium">{{ $b->bill_number }}</span>@endif
                        <span class="block text-xs tabular-nums text-ink-subtle">{{ $b->bill_date && ! str_starts_with((string) $b->bill_date, '0000') ? \Illuminate\Support\Carbon::parse($b->bill_date)->format('d-m-Y') : '—' }}</span></td>
                    <td class="text-ink-muted">{{ $b->academy }}<span class="block text-xs text-ink-subtle">{{ $b->zone }}</span></td>
                    <td>{{ $a['engine'] }}</td>
                    <td class="text-ink-muted">{{ $a['work'] }}@if ($a['subWork'] !== '')<span class="block text-xs text-ink-subtle">{{ $a['subWork'] }}</span>@endif</td>
                    <td class="text-right tabular-nums">{{ number_format((float) $b->total_amount, 2) }}</td>
                    <td>@include('livewire.generators.partials.approval', ['bill' => $b])</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="receipt" title="No bills found">{{ $year || $month || $academy || $approval !== '' ? 'Try another filter.' : 'Generator bills appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
