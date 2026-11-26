@php
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Notification Management' => route('managements.show', '18'), 'Bulk message log' => null]"
                      title="Bulk message log"
                      description="Every bulk WhatsApp message, with how many numbers got it.">
        <x-ui.button icon="message" :href="route('notification.bulk.create')">New bulk message</x-ui.button>
    </x-ui.page-header>

    <x-ui.table>
        <thead>
            <tr>
                <th scope="col">Started</th>
                <th scope="col">Document and message</th>
                <th scope="col" class="num">Numbers</th>
                <th scope="col" class="num">Sent</th>
                <th scope="col" class="num">Failed</th>
                <th scope="col">State</th>
                <th scope="col"><span class="sr-only">Open</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr wire:key="batch-{{ $row->id }}">
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $row->added_date ? Carbon::parse($row->added_date)->format('d M Y, H:i') : '—' }}</td>
                    <td class="max-w-md">
                        <p class="font-medium text-ink">{{ $row->original_filename ?: $row->filename }}</p>
                        @if (trim((string) $row->description) !== '')
                            <p class="line-clamp-2 text-sm text-ink-muted">{{ $row->description }}</p>
                        @endif
                    </td>
                    <td class="num">{{ number_format((int) $row->total_numbers) }}</td>
                    <td class="num">{{ number_format((int) $row->sent_count) }}</td>
                    <td class="num">{{ number_format((int) $row->failed_count) }}</td>
                    <td class="whitespace-nowrap">
                        @if ((int) $row->pending > 0)
                            <x-ui.badge tone="warning" dot>{{ number_format((int) $row->pending) }} waiting</x-ui.badge>
                        @else
                            <x-ui.badge tone="success" dot>Finished</x-ui.badge>
                        @endif
                    </td>
                    <td class="w-px whitespace-nowrap text-right"><x-ui.button size="sm" variant="secondary" :href="route('notification.bulk.status', $row->id)">Open</x-ui.button></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="message" title="No bulk messages yet">Bulk messages you send appear here.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
