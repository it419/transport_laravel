@php
    $stateTones = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
    $distance = fn (float $m) => $m < 1000 ? number_format($m).' m' : number_format($m / 1000, 2).' km';
    $decided = $report->state !== 'pending';
    $confirmChange = fn (string $to) => "This report is already {$report->state}. Change it to {$to}?";
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Vehicle Parking' => null, 'Last-parking reports' => route('parking.reports.index'), ($report->rc_number ?? '#'.$report->park_id) => null]"
                      :title="'Parked at '.($report->parking_type_name ?? $report->parking_type).($report->any_other_name ? ': '.$report->any_other_name : '')"
                      :description="($report->rc_number ?? 'Unknown vehicle').' · reported '.\Illuminate\Support\Carbon::parse($report->added_date)->format('d-m-Y H:i').($report->created_by_name ? ' by '.$report->created_by_name : '')">
        <x-ui.badge :tone="$stateTones[$report->state]" dot>{{ ucfirst($report->state) }}</x-ui.badge>
        @if ($report->archived)<x-ui.badge tone="neutral">Archived</x-ui.badge>@endif
    </x-ui.page-header>

    <x-ui.with-aside>
        <div class="space-y-5">
            <div class="grid gap-5 lg:grid-cols-2">
                <x-ui.card title="Photo" icon="eye">
                    @if ($report->photo)
                        <a href="{{ route('parking.reports.photo', $report->park_id) }}" target="_blank" rel="noopener">
                            <img src="{{ route('parking.reports.photo', $report->park_id) }}" alt="Photo of where {{ $report->rc_number }} was parked" class="max-h-[28rem] w-full rounded-lg object-contain bg-surface-muted"
                                 x-data x-on:error="$el.closest('a').replaceWith(Object.assign(document.createElement('p'), { className: 'text-sm text-ink-subtle', textContent: 'The photo could not be found in the upload folder.' }))">
                        </a>
                    @else
                        <p class="text-sm text-ink-subtle">No usable photo was sent with this report.</p>
                    @endif
                </x-ui.card>
                <x-ui.card title="Where" icon="map">
                    <x-ui.map :points="$points" label="Reported position and the vehicle's assigned places" :fit="true" height="h-[28rem]" />
                </x-ui.card>
            </div>
            <x-ui.card title="Details" icon="clipboard">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 xl:grid-cols-3">
                    <div><dt class="text-xs text-ink-subtle">Vehicle</dt><dd><a href="{{ route('parking.vehicle', $report->vehicle_id) }}" class="font-medium tabular-nums text-ink hover:underline">{{ $report->rc_number ?? '—' }}</a></dd></div>
                    <div><dt class="text-xs text-ink-subtle">Academy</dt><dd class="text-ink">{{ $report->academy_name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-ink-subtle">Parking type</dt><dd class="text-ink">{{ $report->parking_type_name ?? $report->parking_type }}{{ $report->any_other_name ? ' · '.$report->any_other_name : '' }}</dd></div>
                    <div><dt class="text-xs text-ink-subtle">Contact nearby</dt><dd class="text-ink">{{ $report->nearest_contact_person ?: '—' }}
                        @if ($report->nearest_contact_person_number)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $report->nearest_contact_person_number) }}" class="ml-1 tabular-nums text-primary-700 hover:underline dark:text-primary-300">{{ $report->nearest_contact_person_number }}</a>@endif</dd></div>
                    <div><dt class="text-xs text-ink-subtle">Coordinates</dt><dd class="tabular-nums text-ink">
                        @if ($point)<a href="https://www.google.com/maps?q={{ urlencode($point[0].','.$point[1]) }}" target="_blank" rel="noopener" class="hover:underline">{{ number_format($point[0], 6) }}, {{ number_format($point[1], 6) }}</a>@else — @endif</dd></div>
                    <div><dt class="text-xs text-ink-subtle">Reported by</dt><dd class="text-ink">{{ $report->created_by_name ?? '—' }}</dd></div>
                </dl>
            </x-ui.card>
        </div>

        <x-slot:aside>
            <x-ui.card title="Decision" icon="check-circle">
                @if ($decided)
                    <p class="text-sm text-ink">{{ ucfirst($report->state) }}{{ $report->decided_by_name ? ' by '.$report->decided_by_name : '' }}{{ $report->approved_date ? ' on '.\Illuminate\Support\Carbon::parse($report->approved_date)->format('d-m-Y H:i') : '' }}.</p>
                    @if ($report->remarks)<p class="mt-1 text-sm text-ink-muted">“{{ $report->remarks }}”</p>@endif
                @else
                    <p class="text-sm text-ink-muted">Waiting for a decision.</p>
                @endif

                @if (! $report->archived)
                    <div class="mt-4 space-y-3 border-t border-line pt-4">
                        <x-ui.field label="Remarks" for="remarks" name="remarks" hint="Optional. Saved with the decision.">
                            <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="3" maxlength="1000" placeholder="e.g. Checked with the conductor; parked at the gurdwara as usual." />
                        </x-ui.field>
                        <div class="flex gap-2">
                            @if ($decided)
                                <x-ui.button icon="check" wire:click="approve" wire:loading.attr="disabled" wire:confirm="{{ $confirmChange('approved') }}">Approve</x-ui.button>
                                <x-ui.button variant="danger" icon="x" wire:click="reject" wire:loading.attr="disabled" wire:confirm="{{ $confirmChange('rejected') }}">Reject</x-ui.button>
                            @else
                                <x-ui.button icon="check" wire:click="approve" wire:loading.attr="disabled">Approve</x-ui.button>
                                <x-ui.button variant="danger" icon="x" wire:click="reject" wire:loading.attr="disabled">Reject</x-ui.button>
                            @endif
                        </div>
                        <button type="button" x-on:click="$dispatch('open-modal', 'report-archive')" class="text-xs text-ink-subtle hover:text-ink hover:underline">Move to archive</button>
                    </div>
                @else
                    <p class="mt-3 text-xs text-ink-subtle">Archived reports can't be decided.</p>
                @endif
            </x-ui.card>

            <x-ui.card title="Against its parking places" icon="parking">
                @if (! $point)
                    <p class="text-sm text-ink-subtle">The report has no usable position.</p>
                @elseif ($nearestAssigned)
                    <p class="text-sm text-ink">
                        <span @class(['font-semibold tabular-nums', 'text-emerald-700 dark:text-emerald-300' => $nearestAssigned['metres'] <= 100, 'text-amber-700 dark:text-amber-300' => $nearestAssigned['metres'] > 100])>{{ $distance($nearestAssigned['metres']) }}</span>
                        from {{ $nearestAssigned['place']->location_name }}, the nearest of its {{ count($places) }} assigned {{ count($places) === 1 ? 'place' : 'places' }}.
                    </p>
                    <p class="mt-1 text-xs text-ink-subtle">{{ $nearestAssigned['metres'] <= 100 ? 'Within 100 m: it matches its assignment.' : 'More than 100 m away: not one of its assigned places.' }}</p>
                @else
                    <p class="text-sm text-ink-muted">The vehicle has no assigned parking place to compare with.</p>
                @endif
                @if ($nearbySaved !== [])
                    <p class="mt-3 border-t border-line pt-3 text-xs text-ink-subtle">Saved locations within 100 m of the report: {{ implode(', ', array_map(fn ($p) => $p->location_name.' ('.$distance($p->metres).')', $nearbySaved)) }}</p>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    @if (! $report->archived)
        <x-ui.confirm name="report-archive" title="Archive this report?" confirm="Archive" wire:click="archive">
            It leaves the reports list here and in the old system, and stays in the archive.
        </x-ui.confirm>
    @endif
</div>
