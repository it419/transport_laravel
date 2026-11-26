@php
    $fmt = fn ($n) => $n === null ? '—' : number_format((int) $n);
    $signed = fn ($n, $unit) => $n === null ? '—' : (($n > 0 ? '+' : '').number_format((int) $n).' '.$unit);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '—';
    $bill = fn ($id) => route('sso.to-legacy', ['path' => 'trustvehicle/view_trust_vehicle/'.$id]);
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Service Schedule' => $canSchedule ? route('service.schedule') : null, $label.' due' => null]"
                      :title="'Vehicles due for '.strtolower($label)"
                      description="Counted from each vehicle's last {{ strtolower($label) }} bill: due again after its interval in km or in days, whichever comes first.">
        <x-ui.button variant="secondary" icon="file-text"
                     :href="route('service.export', array_filter(['type' => $type, 'academy' => $academyId, 'category' => $categoryId, 'due' => $due, 'q' => $search]))">Export CSV</x-ui.button>
    </x-ui.page-header>

    @if (count($types) > 1)
        <nav class="flex gap-1 rounded-lg border border-line bg-surface p-1 text-sm" aria-label="Due lists">
            @foreach ($types as $t)
                <a href="{{ route('service.due', $t) }}" @class(['flex-1 rounded-md px-3 py-1.5 text-center font-medium', 'bg-primary-600 text-white' => $t === $type, 'text-ink-muted hover:bg-surface-muted' => $t !== $type])
                   @if ($t === $type) aria-current="page" @endif>{{ ucfirst($t) }}</a>
            @endforeach
        </nav>
    @endif

    @php
        $card = fn (string $key) => ['flex flex-col items-stretch justify-start rounded-xl border bg-surface p-4 text-left shadow-card hover:border-line-strong', 'border-primary-500 ring-1 ring-primary-500' => $due === $key, 'border-line' => $due !== $key];
        $work = strtolower($label);
    @endphp
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
        <button type="button" data-testid="overdue-card" wire:click="$set('due', 'overdue')" @class($card('overdue'))>
            <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums text-red-700 dark:text-red-300">{{ $summary['overdue'] }}</span> overdue</p>
            <p class="mt-1 text-xs text-ink-subtle">Over the interval in km or in days since the last {{ $work }}.</p>
        </button>
        <button type="button" data-testid="due-soon-card" wire:click="$set('due', '10')" @class($card('10'))>
            <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums text-amber-700 dark:text-amber-300">{{ $summary['soon'] }}</span> due within 10 days</p>
            <p class="mt-1 text-xs text-ink-subtle">By date, counted from the last {{ $work }} on record; not yet over.</p>
        </button>
        <button type="button" data-testid="never-card" wire:click="$set('due', 'never')" @class($card('never'))>
            <p class="text-sm text-ink-muted"><span @class(['text-2xl font-semibold tabular-nums', 'text-amber-700 dark:text-amber-300' => $summary['never'] > 0, 'text-ink' => $summary['never'] === 0])>{{ $summary['never'] }}</span> never done</p>
            <p class="mt-1 text-xs text-ink-subtle">An interval is set, but no {{ $work }} bill is on record, so nothing can be counted yet.</p>
        </button>
        <div @class($card('none'))>
            <button type="button" data-testid="no-interval-card" wire:click="$set('due', 'none')" class="block w-full text-left">
            <p class="text-sm text-ink-muted"><span @class(['text-2xl font-semibold tabular-nums', 'text-amber-700 dark:text-amber-300' => $summary['none'] + $summary['unscheduled'] > 0, 'text-ink' => $summary['none'] + $summary['unscheduled'] === 0])>{{ $summary['none'] + $summary['unscheduled'] }}</span> with no {{ $work }} interval</p>
            <p class="mt-1 text-xs text-ink-subtle">{{ $summary['none'] }} listed without one; {{ $summary['unscheduled'] }} with no schedule at all, so not listed.</p>
            </button>
            @if ($canSchedule && $summary['none'] + $summary['unscheduled'] > 0)
                <a href="{{ route('service.schedule') }}" class="mt-1 inline-block text-xs text-primary-700 hover:underline dark:text-primary-300">Set them on the schedule page</a>
            @endif
        </div>
        <div class="rounded-xl border border-line bg-surface p-4 shadow-card">
            <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums text-ink">{{ $summary['listed'] }}</span> vehicles in this list</p>
            <p class="mt-1 text-xs text-ink-subtle">{{ $filtered ? 'With the academy, category and search above.' : 'Every vehicle with a schedule row'.($noAcademies ? '.' : ' you can see.') }}</p>
        </div>
    </div>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Search RC number…" wire:model.live.debounce.300ms="search" aria-label="Search RC number" /></div>
            <x-ui.select class="w-full sm:w-52" wire:model.live="academyId" placeholder="All academies" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-48" wire:model.live="categoryId" placeholder="All categories" :options="$categories" aria-label="Category" />
            <x-ui.select class="w-full sm:w-48" wire:model.live="due" placeholder="Any due status" :options="['overdue' => 'Overdue (km or days)', 'expired' => 'Expired (days)', '10' => 'Due within 10 days', 'never' => 'Never done', 'none' => 'No interval set']" aria-label="Due status" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Vehicle</th>
                <th scope="col">Academy / inspector</th>
                <th scope="col">Last {{ strtolower($label) }}</th>
                <th scope="col" class="text-right">Current reading</th>
                <th scope="col" class="text-right">Interval</th>
                <th scope="col" class="text-right">Delay</th>
                <th scope="col" class="text-right">Next due</th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="due-{{ $row->vehicle_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td><span class="font-medium tabular-nums">{{ $row->rc_number }}</span><p class="text-xs text-ink-subtle">{{ $row->maker_model ?: '—' }}</p></td>
                    <td><span class="text-ink">{{ $academies[$row->academy_id] ?? '—' }}</span><p class="text-xs text-ink-subtle">{{ isset($inspectors[$row->academy_id]) ? \App\Support\Name::display($inspectors[$row->academy_id]) : '—' }}</p></td>
                    <td class="whitespace-nowrap">
                        <span class="tabular-nums">{{ $date($row->previous_added_date) }}</span>
                        <p class="text-xs tabular-nums text-ink-subtle">
                            @if ($row->previous_trust_vehicle_id)<a href="{{ $bill($row->previous_trust_vehicle_id) }}" target="_blank" rel="noopener" class="hover:underline">{{ $fmt($row->previous_meter_reading) }} km</a>@else{{ $row->previous_meter_reading === null ? 'No bill yet' : $fmt($row->previous_meter_reading).' km' }}@endif
                        </p>
                    </td>
                    <td class="whitespace-nowrap text-right tabular-nums">
                        @if ($row->latest_trust_vehicle_id)<a href="{{ $bill($row->latest_trust_vehicle_id) }}" target="_blank" rel="noopener" class="hover:underline">{{ $fmt($row->latest_meter_reading) }}</a>@else{{ $fmt($row->latest_meter_reading) }}@endif
                        <p class="text-xs text-ink-subtle">{{ $date($row->latest_added_date) }}</p>
                    </td>
                    <td class="whitespace-nowrap text-right tabular-nums text-ink-muted">{{ $fmt($row->km_interval) }} km<p class="text-xs">{{ $row->days_interval === null ? '—' : $row->days_interval }} days</p></td>
                    <td class="whitespace-nowrap text-right tabular-nums">
                        <span @class(['font-medium', 'text-red-700 dark:text-red-300' => ($row->delay_km ?? 0) > 0, 'text-emerald-700 dark:text-emerald-300' => ($row->delay_km ?? 0) <= 0])>{{ $signed($row->delay_km, 'km') }}</span>
                        <p @class(['text-xs', 'text-red-700 dark:text-red-300' => ($row->delay_days ?? 0) > 0, 'text-emerald-700 dark:text-emerald-300' => ($row->delay_days ?? 0) <= 0])>{{ $signed($row->delay_days, 'days') }}</p>
                    </td>
                    <td class="whitespace-nowrap text-right tabular-nums">{{ $fmt($row->next_due_km) }}<p class="text-xs text-ink-subtle">{{ $date($row->next_due_date) }}</p></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="check-circle" title="Nothing to show">{{ $noAcademies ? 'No academies are assigned to you, so there are no vehicles to show. Ask an admin to add your academies.' : ($due !== '' || $search !== '' || $academyId || $categoryId ? 'No vehicle matches these filters.' : 'No vehicle has a schedule yet.') }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
