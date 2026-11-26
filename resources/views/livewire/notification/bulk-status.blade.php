@php
    use Illuminate\Support\Carbon;
    $total = (int) $batch->total_numbers;
    $finished = $pending === 0;
@endphp
<div class="space-y-5" @unless ($finished) wire:poll.3s="tick" @endunless>
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Notification Management' => route('managements.show', '18'), 'Bulk message log' => route('notification.bulk.log'), 'Status' => null]"
                      title="Bulk message status"
                      :description="'Started '.($batch->added_date ? Carbon::parse($batch->added_date)->format('d M Y, H:i') : '—').'. '.($finished ? 'Every number has been tried.' : 'Sending 25 numbers at a time; it carries on in the background if you close this page.')" />

    <x-ui.with-aside>
        <x-ui.card>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm text-ink-muted">Tried</p>
                    <p class="text-4xl font-semibold tabular-nums text-ink">{{ number_format($done) }} <span class="text-xl font-normal text-ink-muted">of {{ number_format($total) }}</span></p>
                </div>
                <div class="flex gap-3">
                    <x-ui.badge tone="success" dot>{{ number_format((int) $batch->sent_count) }} sent</x-ui.badge>
                    <x-ui.badge :tone="(int) $batch->failed_count ? 'danger' : 'neutral'" dot>{{ number_format((int) $batch->failed_count) }} failed</x-ui.badge>
                    <x-ui.badge tone="neutral" dot>{{ number_format($pending) }} waiting</x-ui.badge>
                </div>
            </div>
            <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-surface-muted ring-1 ring-line" aria-hidden="true">
                <div class="h-full rounded-full bg-emerald-500 transition-[width] duration-500" style="width: {{ $total > 0 ? min(100, round($done / $total * 100)) : 100 }}%"></div>
            </div>
            <div class="mt-4">
                @if ($finished)
                    <x-ui.alert tone="success" title="Finished">Every number has been tried.</x-ui.alert>
                @elseif ($note === 'waiting')
                    <x-ui.alert tone="warning">WhatsApp's own queue is full; sending carries on when it has room.</x-ui.alert>
                @elseif ($note === 'busy')
                    <x-ui.alert tone="info">The background sender is working on this batch right now.</x-ui.alert>
                @elseif ($note === 'unreachable')
                    <x-ui.alert tone="danger">WhatsApp cannot reach the document (uploads are not on S3 here), so nothing more is sent.</x-ui.alert>
                @else
                    <p class="text-sm text-ink-muted" wire:loading.remove wire:target="tick">Sending…</p>
                @endif
            </div>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Document and message" icon="file-text">
                <p class="text-sm font-medium text-ink">{{ $batch->original_filename ?: $batch->filename }}</p>
                @if (trim((string) $batch->description) !== '')
                    <p class="mt-2 whitespace-pre-line text-sm text-ink-muted">{{ $batch->description }}</p>
                @endif
                <p class="mt-2 text-xs text-ink-subtle">{{ (int) $batch->skipped_count }} {{ (int) $batch->skipped_count === 1 ? 'line' : 'lines' }} of the CSV left out (not a number).</p>
            </x-ui.card>
            @if ($failedNumbers->isNotEmpty())
                <x-ui.card title="Not accepted by WhatsApp" icon="x-circle" :meta="(int) $batch->failed_count > 50 ? 'first 50' : null">
                    <p class="text-sm tabular-nums text-ink-muted">{{ $failedNumbers->implode(', ') }}</p>
                </x-ui.card>
            @endif
        </x-slot:aside>
    </x-ui.with-aside>
</div>
