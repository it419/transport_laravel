@php
    use Illuminate\Support\Carbon;
    use App\Support\Name;
    $pending = (int) $r->resolved_status === 0;
    $incident = Carbon::parse($r->incident_date)->startOfDay();
    $days = $pending ? (int) $incident->diffInDays(now()->startOfDay(), false) : null;
    $resolvedOn = $r->resolved_date ? Carbon::parse($r->resolved_date) : null;
    $settledIn = $resolvedOn ? (int) $incident->diffInDays($resolvedOn->copy()->startOfDay()) : null;
    $person = fn (?string $name) => trim((string) $name) !== '' ? Name::display($name) : '—';
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Strike & Settlement' => route('strike.index'), ($r->academy_name ?: 'Strike') => null]"
                      :title="'Strike at '.($r->academy_name ?: 'academy')" :description="($r->zone_name ?: '—').' · '.$incident->format('d-M-Y')">
        @if ($pending && $canManage)
            <x-ui.button variant="secondary" icon="wrench" :href="route('strike.edit', $r->settlement_id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <x-ui.card title="What happened" icon="alert-triangle" class="lg:col-span-2">
            <p class="whitespace-pre-line text-sm leading-relaxed text-ink">{{ $r->description }}</p>
            <dl class="mt-5 grid gap-4 border-t border-line pt-4 text-sm sm:grid-cols-2">
                <div><dt class="text-ink-subtle">Academy</dt><dd class="text-ink">{{ $r->academy_name ?: '—' }}</dd></div>
                <div><dt class="text-ink-subtle">Zone</dt><dd class="text-ink">{{ $r->zone_name ?: '—' }}</dd></div>
                <div><dt class="text-ink-subtle">Recorded by</dt><dd class="text-ink">{{ $person($r->added_by_name) }}, {{ Carbon::parse($r->added_date)->format('d-M-Y') }}</dd></div>
                <div>
                    <dt class="text-ink-subtle">Notice / document</dt>
                    <dd class="text-ink">
                        @if (! $r->document)
                            <span class="text-ink-subtle">None</span>
                        @elseif ($documentHere)
                            <a href="{{ route('strike.document', [$r->settlement_id, 'document']) }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline dark:text-primary-300">Open document</a>
                        @else
                            <span class="text-ink-muted">{{ $r->document }} is not on this server (it may only exist where the old system runs).</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </x-ui.card>

        <x-ui.card title="Settlement" icon="check-circle">
            @if ($pending)
                <x-ui.badge tone="warning" dot>Pending</x-ui.badge>
                <p class="mt-3 text-sm text-ink-muted" title="Days since the incident date">{{ $days < 0 ? 'Future date (recorded ahead of time)' : 'Open '.$days.' '.($days === 1 ? 'day' : 'days') }}</p>
            @else
                <x-ui.badge tone="success" dot>Resolved</x-ui.badge>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-ink-subtle">Remarks</dt><dd class="whitespace-pre-line text-ink">{{ $r->resolved_remarks ?: '—' }}</dd></div>
                    <div>
                        <dt class="text-ink-subtle">Resolved</dt>
                        <dd class="text-ink">{{ $resolvedOn?->format('d-M-Y') ?? '—' }}@if ($settledIn !== null) <span class="text-ink-subtle">· Settled in {{ $settledIn }} {{ $settledIn === 1 ? 'day' : 'days' }}</span>@endif</dd>
                    </div>
                    <div><dt class="text-ink-subtle">By</dt><dd class="text-ink">{{ $person($r->resolved_by_name) }}</dd></div>
                    <div>
                        <dt class="text-ink-subtle">Settlement document</dt>
                        <dd>
                            @if (! $r->settlement_document)
                                <span class="text-ink-subtle">None</span>
                            @elseif ($settlementHere)
                                <a href="{{ route('strike.document', [$r->settlement_id, 'settlement-document']) }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline dark:text-primary-300">Open settlement document</a>
                            @else
                                <span class="text-ink-muted">{{ $r->settlement_document }} is not on this server.</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            @endif
        </x-ui.card>
    </div>
</div>
