@php
    use App\Queries\Tour\TourQuery;
    use App\Support\Name;
    use Illuminate\Support\Carbon;
    $person = fn (?string $name) => trim((string) $name) !== '' ? Name::display($name) : '—';
    $dates = TourQuery::tourDate($t->from_date).($t->to_date !== $t->from_date ? ' – '.TourQuery::tourDate($t->to_date) : '');
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Special Tour/Trip' => route('managements.show', '48'), 'Tour listing' => route('tour.index'), 'Tour '.$t->tour_id => null]"
                      :title="trim($t->from_tour).' → '.trim($t->to_tour)" :description="($t->academy_name ?: '—').' · '.$dates">
        @if (! $approved && $canEdit)
            <x-ui.button variant="secondary" icon="wrench" :href="route('tour.edit', $t->tour_id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <x-ui.card title="Tour" icon="route">
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-subtle">Academy</dt><dd class="text-ink">{{ $t->academy_name ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Tour type</dt><dd class="text-ink">{{ TourQuery::clean($t->type_name) ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Dates</dt><dd class="tabular-nums text-ink">{{ $dates }}</dd></div>
                    <div><dt class="text-ink-subtle">From</dt><dd class="text-ink">{{ $t->from_tour }}</dd></div>
                    <div><dt class="text-ink-subtle">To</dt><dd class="text-ink">{{ $t->to_tour }}</dd></div>
                    <div><dt class="text-ink-subtle">Distance</dt><dd class="tabular-nums text-ink">{{ $t->distance }} km</dd></div>
                    <div><dt class="text-ink-subtle">Vehicle</dt><dd class="text-ink">{{ $t->vehicle_no }}</dd></div>
                    <div><dt class="text-ink-subtle">Seats</dt><dd class="tabular-nums text-ink">{{ $t->seat_capacity }}</dd></div>
                    <div><dt class="text-ink-subtle">Entered by</dt><dd class="text-ink">{{ $person($t->added_by_name) }}, {{ Carbon::parse($t->added_date)->format('d M Y') }}</dd></div>
                    <div class="sm:col-span-3"><dt class="text-ink-subtle">Remarks</dt><dd class="whitespace-pre-line text-ink">{{ $t->remarks ?: '—' }}</dd></div>
                </dl>
            </x-ui.card>

            <x-ui.card title="Vendor and payment" icon="receipt">
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-subtle">Vendor</dt><dd class="text-ink">{{ $t->vendor }}</dd></div>
                    <div><dt class="text-ink-subtle">Mobile</dt><dd class="tabular-nums text-ink">{{ $t->vendor_contact }}</dd></div>
                    <div><dt class="text-ink-subtle">Amount</dt><dd class="text-lg font-semibold tabular-nums text-ink">{{ TourQuery::money($t->amount) }}</dd></div>
                    <div><dt class="text-ink-subtle">Bank</dt><dd class="text-ink">{{ $t->bank_name ? TourQuery::clean($t->bank_name) : 'Not in the Banks list' }}</dd></div>
                    <div><dt class="text-ink-subtle">Account</dt><dd class="tabular-nums text-ink">{{ $t->vendor_account }}</dd></div>
                    <div><dt class="text-ink-subtle">IFSC · Branch</dt><dd class="text-ink">{{ $t->vendor_ifsc }} · {{ $t->vendor_branch }}</dd></div>
                </dl>
            </x-ui.card>
        </div>

        <div class="space-y-5">
            <x-ui.card title="Approval" icon="shield-check">
                <div class="flex items-center justify-between gap-3">
                    @if ($approved)
                        <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                    @else
                        <x-ui.badge tone="warning" dot>Waiting for approval</x-ui.badge>
                    @endif
                    @if ($canApprove)
                        @if ($approved)
                            <x-ui.button size="sm" variant="secondary" x-on:click="$dispatch('open-modal', 'undo-tour')">Undo approval</x-ui.button>
                        @else
                            <x-ui.button size="sm" x-on:click="$dispatch('open-modal', 'approve-tour')">Approve</x-ui.button>
                        @endif
                    @endif
                </div>
                @if ($history === [])
                    <p class="mt-3 text-sm text-ink-subtle">No approval recorded yet{{ $approved ? ' (approved in the old system, which kept no name or time)' : '' }}.</p>
                @else
                    <ol class="mt-4 space-y-3 border-t border-line pt-3">
                        @foreach ($history as $entry)
                            <li class="text-sm" wire:key="approval-{{ $loop->index }}">
                                <div class="font-medium text-ink">{{ $entry['approved'] ? 'Approved' : 'Approval undone' }}</div>
                                <div class="text-ink-muted">{{ $person($entry['by']) }}</div>
                                <div class="text-xs tabular-nums text-ink-subtle">{{ Carbon::parse($entry['at'])->format('d M Y, H:i') }}</div>
                            </li>
                        @endforeach
                    </ol>
                    @if ($changedElsewhere)
                        <p class="mt-3 border-t border-line pt-3 text-xs text-ink-subtle">The approval was changed in the old system since, which keeps no name or time.</p>
                    @endif
                @endif
            </x-ui.card>

            <x-ui.card title="Bill or document" icon="file-text">
                @if ($document === null)
                    <p class="text-sm text-ink-subtle">No document was uploaded{{ $failedUpload ? ' (the upload failed when the tour was entered in the old system)' : '' }}. Add one by editing the tour.</p>
                @elseif ($documentHere)
                    <a href="{{ route('tour.document', $t->tour_id) }}" target="_blank" rel="noopener" class="text-sm text-primary-700 hover:underline dark:text-primary-300">Open document</a>
                @else
                    <p class="text-sm text-ink-muted">{{ $document }} is missing from the file store.</p>
                @endif
            </x-ui.card>
        </div>
    </div>

    @if ($canApprove)
        <x-ui.confirm name="approve-tour" title="Approve this tour?" confirm="Approve" tone="primary" wire:click="approve">
            Your name and the time are recorded. An approved tour can no longer be edited or removed.
        </x-ui.confirm>
        <x-ui.confirm name="undo-tour" title="Undo the approval?" confirm="Undo approval" tone="primary" wire:click="undo">
            The tour goes back to waiting for approval and can be edited again. Your name and the time are recorded.
        </x-ui.confirm>
    @endif
</div>
