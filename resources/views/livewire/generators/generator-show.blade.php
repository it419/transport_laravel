@php($day = fn ($d) => $d && ! str_starts_with((string) $d, '0000') ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '—')
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Generator Management' => route('managements.show', '43'), 'Generators' => route('generators.index'), $g->engine_no => null]"
                      :title="'Generator '.$g->engine_no"
                      :description="$about['manufacturer'].' · '.$about['kva'].' kVA · '.$about['academy'].' ('.$about['zone'].')'">
        @if ($canAddBill)
            <x-ui.button variant="secondary" icon="receipt" :href="route('generators.bills.create', ['generator' => $g->id])">Add bill</x-ui.button>
        @endif
        @if ($canEdit)
            <x-ui.button variant="secondary" icon="wrench" :href="route('generators.edit', $g->id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-ui.card><p class="text-sm text-ink-subtle">Spend {{ $year }}</p><p class="text-3xl font-semibold tabular-nums text-ink">Rs. {{ number_format($spend, 2) }}</p>
            <p class="text-xs text-ink-subtle">Bills dated April to March, any approval</p></x-ui.card>
        <x-ui.card><p class="text-sm text-ink-subtle">Bills</p><p class="text-3xl font-semibold tabular-nums text-ink">{{ $billCount }}</p></x-ui.card>
        <x-ui.card><p class="text-sm text-ink-subtle">Last meter reading</p>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $readings === [] ? '—' : number_format(end($readings)['reading']) }}</p>
            <p class="text-xs text-ink-subtle">{{ $readings === [] ? 'No bill has a reading' : 'On the bill of '.end($readings)['date'] }}</p></x-ui.card>
    </div>

    <x-ui.with-aside>
        @if (! $canListBills)
            <x-ui.empty-state icon="receipt" title="Bills">Seeing this generator's bills needs the bill list permission.</x-ui.empty-state>
        @else
        <x-ui.table>
            <x-slot:toolbar><h2 class="text-sm font-semibold text-ink">Bills</h2>
                @if ($billCount > count($bills))<span class="ml-auto text-xs text-ink-subtle">The latest {{ count($bills) }} of {{ $billCount }}</span>@endif
            </x-slot:toolbar>
            <thead><tr><th scope="col">Bill</th><th scope="col">Work</th><th scope="col" class="text-right">Amount</th><th scope="col" class="text-right">Meter</th><th scope="col">Approval</th></tr></thead>
            <tbody>
                @forelse ($bills as $b)
                    <tr wire:key="bill-{{ $b->id }}">
                        <td>@if ($canSeeBills)<a href="{{ route('generators.bills.show', $b->id) }}" class="font-medium hover:underline">{{ $b->bill_number }}</a>@else{{ $b->bill_number }}@endif
                            <span class="block text-xs tabular-nums text-ink-subtle">{{ $day($b->bill_date) }}</span></td>
                        <td class="text-ink-muted">{{ $billAbout[$b->id]['work'] }}</td>
                        <td class="text-right tabular-nums">{{ number_format((float) $b->total_amount, 2) }}</td>
                        <td class="text-right tabular-nums text-ink-muted">{{ (int) $b->meter_reading ?: '—' }}</td>
                        <td>@include('livewire.generators.partials.approval', ['bill' => $b])</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty-state icon="receipt" title="No bills">Bills for this generator appear here.</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        @endif

        <x-slot:aside>
            <x-ui.card title="Details" icon="info">
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    @foreach (['Type' => $g->generator_type, 'Fuel' => $g->fuel_type, 'Cooling' => $g->cooling_type, 'Cylinders' => $g->no_of_cylinders, 'Base' => $g->base_type,
                        'Average' => $g->average, 'Made' => $day($g->manufacturing_date), 'Bought' => $day($g->purchase_date)] as $label => $value)
                        <div><dt class="text-ink-subtle">{{ $label }}</dt><dd class="text-ink">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                <div class="mt-4 space-y-1 border-t border-line pt-3 text-sm">
                    @foreach (['attachment' => 'Attachment', 'another_attachment' => 'Another attachment', 'picture' => 'Picture'] as $kind => $label)
                        @if (trim((string) $g->{$kind}) !== '')
                            <a href="{{ route('generators.document', [$g->id, $kind]) }}" target="_blank" rel="noopener" class="flex items-center gap-2 font-medium text-primary-700 hover:underline dark:text-primary-300"><x-ui.icon name="file-text" class="h-4 w-4" />{{ $label }}</a>
                        @endif
                    @endforeach
                </div>
            </x-ui.card>
            <x-ui.card title="Meter readings" icon="chart">
                @if ($readings === [])
                    <p class="text-sm text-ink-muted">No bill has a meter reading yet.</p>
                @else
                    <ul class="space-y-1 text-sm">
                        @foreach (array_slice(array_reverse($readings), 0, 12) as $r)
                            <li class="flex justify-between gap-3"><span class="tabular-nums text-ink-muted">{{ $r['date'] }}</span><span class="tabular-nums text-ink">{{ number_format($r['reading']) }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-ink-subtle">From the bills, newest first.</p>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
