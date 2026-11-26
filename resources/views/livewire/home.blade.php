@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $dmy = fn (?string $date) => $date ? \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') : null;
@endphp
<div class="space-y-5">
    {{-- Greeting, date, freshness of the figures --}}
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3 animate-fade-up">
        <div class="min-w-0">
            <p class="text-xs font-medium text-ink-subtle">{{ now()->format('l, d-m-Y') }}</p>
            <h2 class="mt-0.5 text-2xl font-semibold tracking-tight text-ink">{{ $greeting }}, {{ $user->displayFirstName() }}</h2>
            @if ($isAdmin)
                <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-ink-subtle">
                    Organisation overview · figures from {{ \Illuminate\Support\Carbon::parse($generatedAt)->format('h:i A') }}
                    <button type="button" wire:click="refreshFigures" wire:loading.attr="disabled" wire:target="refreshFigures"
                            class="inline-flex items-center gap-1 font-medium text-primary-700 hover:underline disabled:opacity-60 dark:text-gold-300">
                        <span wire:loading.remove wire:target="refreshFigures">Refresh</span>
                        <span wire:loading wire:target="refreshFigures">Refreshing…</span>
                    </button>
                </p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button variant="secondary" icon="search" x-on:click="$dispatch('open-search')">Find a page <kbd class="ml-1 hidden rounded border border-line px-1 font-sans text-[11px] text-ink-subtle sm:inline">Ctrl K</kbd></x-ui.button>
            <x-ui.button variant="secondary" icon="arrow-up-right" :href="route('sso.to-legacy', ['path' => $isAdmin ? 'admindashboard' : 'staffdashboard'])">Current system</x-ui.button>
        </div>
    </div>

    @if (! $hasMenu)
        <x-ui.alert tone="danger">You are not authorised to access this page.</x-ui.alert>
    @endif

    @if ($isAdmin)
        {{-- Headline totals as one strip; each figure gets one line of real context where there is any --}}
        <section class="grid grid-cols-2 overflow-hidden rounded-lg border border-line bg-line shadow-card gap-px animate-fade-up [animation-delay:60ms] lg:grid-cols-4" aria-label="Totals">
            @foreach ([
                ['Active vehicles', $totals['vehicles'], 'bus', $fleet['date'] ? number_format($fleet['running']).' on the road · '.$dmy($fleet['date']) : null],
                ['Active staff', $totals['staff'], 'users', $attendance['date'] ? number_format($attendance['groups']['present']).' present · '.$dmy($attendance['date']) : null],
                ['Academies', $totals['academies'], 'building', null],
                ['Active routes', $totals['routes'], 'route', null],
            ] as [$label, $value, $icon, $context])
                <div class="bg-surface px-4 py-3.5">
                    <div class="flex items-center gap-1.5 text-[13px] font-medium text-ink-subtle">
                        <x-ui.icon :name="$icon" class="h-3.5 w-3.5" />{{ $label }}
                    </div>
                    <div class="mt-1 text-2xl font-semibold tracking-tight text-ink tabular-nums" x-data="countUp({{ (int) $value }})">{{ number_format($value) }}</div>
                    <div class="mt-0.5 flex min-h-4 items-start gap-1.5 text-xs leading-4 text-ink-subtle">
                        @if ($context)
                            <span class="mt-[5px] h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500" aria-hidden="true"></span><span>{{ $context }}</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </section>

        <div class="grid gap-5 xl:grid-cols-12">
            {{-- Fleet on the road --}}
            <x-ui.card title="Fleet on the road" icon="bus" class="xl:col-span-8 animate-fade-up [animation-delay:140ms]" body-class="flex flex-col"
                       info="Latest mark per vehicle on the last day with app vehicle attendance, like the incentive reports in the current system. Running = on time or late. Changed bus = the trip ran with another vehicle."
                       :meta="$fleet['date'] ? $dmy($fleet['date']) : null">
                <x-slot:actions>
                    <x-ui.button size="sm" variant="ghost" icon="arrow-up-right" :href="$fleetUrl">Verify</x-ui.button>
                </x-slot:actions>
                @if ($fleet['date'])
                    <div class="grid grid-cols-2 gap-px overflow-hidden rounded-md border border-line bg-line sm:grid-cols-5 [&>*:last-child]:col-span-2 sm:[&>*:last-child]:col-span-1">
                        @foreach ([
                            ['On time', $fleet['on_time'], 'success'],
                            ['Late', $fleet['late'], 'warning'],
                            ['Absent', $fleet['absent'], 'danger'],
                            ['Changed bus', $fleet['changed'], 'neutral'],
                            ['Not marked', $fleet['not_marked'], 'neutral'],
                        ] as [$label, $count, $tone])
                            <div class="bg-surface px-3 py-2.5">
                                <x-ui.badge :tone="$tone" dot>{{ $label }}</x-ui.badge>
                                <div class="mt-1.5 text-lg font-semibold tabular-nums text-ink" x-data="countUp({{ (int) $count }})">{{ number_format($count) }}</div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-5 flex min-h-48 flex-1 flex-col">
                        <div class="mb-2 flex flex-wrap items-baseline justify-between gap-x-3">
                            <p class="text-xs font-medium text-ink-muted">Vehicles running, last 14 days</p>
                            @if ($openIssues > 0)
                                <a href="{{ $issuesUrl }}" class="inline-flex items-center gap-1 text-xs font-medium text-red-700 hover:underline dark:text-red-300">
                                    <x-ui.icon name="alert-triangle" class="h-3.5 w-3.5" />{{ $openIssues }} unresolved {{ \Illuminate\Support\Str::plural('issue', $openIssues) }} · 7 days
                                </a>
                            @else
                                <span class="inline-flex items-center gap-1 text-xs text-ink-subtle"><x-ui.icon name="check-circle" class="h-3.5 w-3.5 text-emerald-600" />No unresolved CTS issues in 7 days</span>
                            @endif
                        </div>
                        <x-chart.columns class="flex flex-1 flex-col" caption="Vehicles running per day" height="min-h-32 flex-1" :points="array_map(fn ($d) => [
                            'label' => \Illuminate\Support\Carbon::parse($d['date'])->format('d'),
                            'value' => $d['running'],
                            'display' => number_format($d['running']),
                            'hint' => \Illuminate\Support\Carbon::parse($d['date'])->format('D, d-m-Y'),
                        ], $fleet['trend'])" />
                    </div>
                @else
                    <x-ui.empty-state icon="bus" title="No vehicle attendance has been marked yet." />
                @endif
            </x-ui.card>

            {{-- Waiting for approval --}}
            <x-ui.card title="Waiting for approval" icon="clipboard" class="xl:col-span-4 animate-fade-up [animation-delay:200ms]" flush
                       info="Each count opens its list in the current system, already signed in. Extra km claims wait for the extra-km in-charge, not the admin.">
                <ul class="divide-y divide-line">
                    @foreach ($approvals as $item)
                        <li>
                            <a href="{{ $item['url'] }}" class="group flex items-center gap-3 px-4 py-3 transition-colors hover:bg-surface-muted">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-line text-ink-subtle group-hover:border-line-strong group-hover:text-ink">
                                    <x-ui.icon :name="$item['icon']" class="h-4 w-4" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-medium text-ink">{{ $item['label'] }}</span>
                                    <span class="block truncate text-xs text-ink-subtle">{{ $item['hint'] }}</span>
                                </span>
                                <span @class([
                                    'rounded-md px-2 py-0.5 text-sm font-semibold tabular-nums',
                                    'bg-gold-50 text-gold-800 dark:bg-gold-400/15 dark:text-gold-200' => $item['count'] > 0,
                                    'text-ink-subtle' => $item['count'] === 0,
                                ]) x-data="countUp({{ (int) $item['count'] }})">{{ number_format($item['count']) }}</span>
                                <x-ui.icon name="chevron-right" class="h-4 w-4 text-ink-subtle/60 transition-transform group-hover:translate-x-0.5 group-hover:text-ink" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>

            {{-- Vehicle document expiries --}}
            <x-ui.card title="Vehicle documents" icon="file-text" class="xl:col-span-7 animate-fade-up [animation-delay:260ms]" flush meta="Active vehicles"
                       info="Same rules as the vehicle list in the current system: expiring = within 30 days; e-bikes only count insurance; agreements only for vehicle type 2. Vehicles without a date are not counted.">
                <div class="flex flex-wrap gap-2 border-b border-line px-4 py-3">
                    <x-ui.badge tone="danger" icon="x-circle">{{ number_format($expiries['vehicles_expired']) }} vehicles with an expired document</x-ui.badge>
                    <x-ui.badge tone="warning" icon="alert-triangle">{{ number_format($expiries['vehicles_expiring']) }} with one expiring soon</x-ui.badge>
                </div>
                <div class="overflow-x-auto">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th scope="col">Document</th>
                                <th scope="col" class="num">Expired</th>
                                <th scope="col" class="num">Expiring</th>
                                <th scope="col" class="num">Valid</th>
                                <th scope="col" class="hidden w-2/5 min-w-32 sm:table-cell"><span class="sr-only">Split</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($expiries['documents'] as $document => $c)
                                @php $dated = max(1, $c['expired'] + $c['expiring'] + $c['valid']); @endphp
                                <tr>
                                    <td class="font-medium">{{ $document }}</td>
                                    <td class="num {{ $c['expired'] ? 'font-semibold text-red-700 dark:text-red-300' : 'text-ink-subtle' }}">{{ number_format($c['expired']) }}</td>
                                    <td class="num {{ $c['expiring'] ? 'font-semibold text-amber-700 dark:text-amber-300' : 'text-ink-subtle' }}">{{ number_format($c['expiring']) }}</td>
                                    <td class="num text-ink-muted">{{ number_format($c['valid']) }}</td>
                                    <td class="hidden sm:table-cell">
                                        <div class="flex h-1.5 origin-left gap-px overflow-hidden rounded-full bg-surface-muted animate-grow-x [animation-delay:500ms]" title="Expired {{ $c['expired'] }} · Expiring {{ $c['expiring'] }} · Valid {{ $c['valid'] }}" aria-hidden="true">
                                            <span class="bg-red-500 dark:bg-red-500/75" style="width: {{ $c['expired'] / $dated * 100 }}%"></span>
                                            <span class="bg-amber-400 dark:bg-amber-400/80" style="width: {{ $c['expiring'] / $dated * 100 }}%"></span>
                                            <span class="bg-emerald-500 dark:bg-emerald-500/70" style="width: {{ $c['valid'] / $dated * 100 }}%"></span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.card>

            {{-- Staff attendance on the latest day --}}
            <x-ui.card title="Staff attendance" icon="calendar-check" class="xl:col-span-5 animate-fade-up [animation-delay:320ms]"
                       info="The last day with staff attendance. Present rate = present ÷ marked, leaving out holidays and weekly offs; half days are not counted as present."
                       :meta="$attendance['date'] ? $dmy($attendance['date']).' · '.number_format($attendance['total']).' marked' : null">
                @if ($attendance['date'])
                    <x-dashboard.attendance-summary :attendance="$attendance" />
                @else
                    <x-ui.empty-state icon="calendar-check" title="No attendance has been marked yet." />
                @endif
            </x-ui.card>

            {{-- Diesel bill spend --}}
            @php
                $latest = $diesel['months'][5];
                $previous = $diesel['months'][4];
            @endphp
            <x-ui.card title="Diesel bills" icon="fuel" class="xl:col-span-12 animate-fade-up [animation-delay:380ms]" meta="Approved, by bill month"
                       info="Base amount (contract plus diesel adjustment) before extras and deductions, as in the academy expense report. Bills for a month keep arriving after it ends, so the latest month is compared only once it has about as many bills as the month before.">
                <div class="grid gap-6 lg:grid-cols-[minmax(0,13rem)_1fr]">
                    <dl class="grid grid-cols-2 gap-4 lg:grid-cols-1 lg:content-start">
                        <div>
                            <dt class="text-xs font-medium text-ink-subtle">{{ $latest['label'] }}</dt>
                            <dd class="mt-0.5 text-2xl font-semibold tracking-tight tabular-nums text-ink" title="{{ \App\Support\Inr::full($latest['amount']) }}">{{ \App\Support\Inr::short($latest['amount']) }}</dd>
                            <dd class="mt-1 flex flex-wrap items-center gap-2 text-xs text-ink-subtle">
                                {{ number_format($latest['bills']) }} {{ \Illuminate\Support\Str::plural('bill', $latest['bills']) }}
                                @if ($diesel['change'] !== null)
                                    <x-ui.badge :tone="$diesel['change'] > 0 ? 'warning' : 'success'">
                                        {{ $diesel['change'] > 0 ? '▲' : ($diesel['change'] < 0 ? '▼' : '') }} {{ abs($diesel['change']) }}% vs {{ \Illuminate\Support\Str::before($previous['label'], ' ') }}
                                    </x-ui.badge>
                                @elseif (! $diesel['comparable'] && $previous['bills'] > 0)
                                    <x-ui.badge tone="neutral">In progress</x-ui.badge>
                                @endif
                            </dd>
                        </div>
                        <div class="lg:border-t lg:border-line lg:pt-4">
                            <dt class="text-xs font-medium text-ink-subtle">{{ $previous['label'] }}</dt>
                            <dd class="mt-0.5 text-lg font-semibold tabular-nums text-ink" title="{{ \App\Support\Inr::full($previous['amount']) }}">{{ \App\Support\Inr::short($previous['amount']) }}</dd>
                            <dd class="mt-1 text-xs text-ink-subtle">{{ number_format($previous['bills']) }} {{ \Illuminate\Support\Str::plural('bill', $previous['bills']) }}</dd>
                        </div>
                    </dl>
                    <x-chart.columns caption="Approved diesel bill amount per month" height="h-40" :points="array_map(fn ($m) => [
                        'label' => \Illuminate\Support\Str::before($m['label'], ' '),
                        'value' => $m['amount'],
                        'display' => \App\Support\Inr::short($m['amount']),
                        'hint' => $m['label'].' · '.number_format($m['bills']).' bills',
                    ], $diesel['months'])" />
                </div>
            </x-ui.card>
        </div>
    @else
        <div class="grid items-start gap-5 lg:grid-cols-5">
            {{-- Own attendance this month --}}
            <x-ui.card title="My attendance" icon="user" :meta="\Illuminate\Support\Carbon::parse($mine['month'].'-01')->format('F Y')" class="lg:col-span-2 animate-fade-up [animation-delay:80ms]"
                       info="Your attendance marks this month. Present rate = present ÷ marked days, leaving out holidays and weekly offs; half days are not counted as present.">
                @if ($mine['total'] > 0)
                    <x-dashboard.attendance-summary :attendance="$mine" />
                @else
                    <x-ui.empty-state icon="calendar-check" title="No attendance marked for you this month." />
                @endif
            </x-ui.card>

            {{-- Notices for the user's role (CI3 "Staff Notifications") --}}
            <x-ui.card title="Notices" icon="bell" flush class="lg:col-span-3 animate-fade-up [animation-delay:140ms]">
                <x-slot:actions>
                    <x-ui.badge :tone="count($notices) ? 'accent' : 'neutral'">{{ count($notices) }}</x-ui.badge>
                </x-slot:actions>
                @if ($notices === [])
                    <x-ui.empty-state icon="bell" title="No notices for your role." />
                @else
                    <ul class="scrollbar-thin max-h-[36rem] divide-y divide-line overflow-y-auto">
                        @foreach ($notices as $notice)
                            @php $long = mb_strlen($notice['description']) > 240 || substr_count($notice['description'], "
") > 3; @endphp
                            <li class="px-4 py-3" x-data="{ more: false }">
                                <div class="text-sm leading-relaxed text-ink" @if ($long) :class="more || 'line-clamp-4'" @endif>{!! nl2br(e($notice['description'])) !!}</div>
                                @if ($long)
                                    <button type="button" class="mt-1 text-xs font-medium text-primary-700 hover:underline dark:text-gold-300" @click="more = ! more" x-text="more ? 'Show less' : 'Show more'">Show more</button>
                                @endif
                                <div class="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-ink-subtle">
                                    <span class="tabular-nums">{{ \Illuminate\Support\Carbon::parse($notice['added_date'])->format('d-m-Y h:i A') }}</span>
                                    @if ($notice['document'])
                                        <a href="{{ route('notification.document', $notice['id']) }}"
                                           target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-primary-700 hover:underline dark:text-gold-300">
                                            <x-ui.icon name="file-text" class="h-3.5 w-3.5" />
                                            Document
                                        </a>
                                    @endif
                                    {{-- CI3's OK button (disable_notification): tells the office this person has read it --}}
                                    @if ($notice['seen'])
                                        <span class="ml-auto inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300"><x-ui.icon name="check" class="h-3.5 w-3.5" />Seen</span>
                                    @else
                                        <x-ui.button size="sm" variant="secondary" icon="check" class="ml-auto" wire:click="markSeen({{ $notice['id'] }})" wire:loading.attr="disabled" wire:target="markSeen({{ $notice['id'] }})">OK, I've read it</x-ui.button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>
    @endif
</div>
