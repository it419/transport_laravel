@php
    use App\Queries\Notice\NoticeQuery;
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Issue Notice' => route('managements.show', '34'), 'Issued notices' => null]"
                      title="Issued notices"
                      description="Notices given to staff and vendors of your academies, with the WhatsApp each was sent.">
        <x-ui.button variant="secondary" icon="arrow-up-right" :href="$csv">Export CSV</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="file-text" :href="route('notice.create')">Issue notice</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-28" wire:model.live="year" placeholder="Any year" :options="$years" aria-label="Year issued" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="month" placeholder="Any month" :options="$months" aria-label="Month issued" />
            <x-ui.select class="w-full sm:w-52" wire:model.live="type" placeholder="Any notice type" :options="NoticeQuery::TYPES" aria-label="Notice type" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="kind" placeholder="Staff or vendor" :options="NoticeQuery::KINDS" aria-label="Staff or vendor" />
            <x-ui.select class="w-full sm:w-48" wire:model.live="academy" placeholder="Any academy" :options="$academies" aria-label="Academy" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Issued to</th>
                <th scope="col">Notice</th>
                <th scope="col">Description</th>
                <th scope="col">Issued</th>
                <th scope="col"><span class="sr-only">Open</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="notice-{{ $row->notice_id }}">
                    <td>
                        <a href="{{ route('notice.show', $row->notice_id) }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">{{ $row->person_name ?: '—' }}</a>
                        <div class="text-xs text-ink-subtle">
                            <x-ui.badge :tone="$row->staff_type === 'Vendor' ? 'accent' : 'neutral'">{{ $row->staff_type }}</x-ui.badge>
                            {{ $row->person_detail }}{{ $row->academy_names ? ' · '.$row->academy_names : '' }}
                        </div>
                    </td>
                    <td class="whitespace-nowrap">{{ NoticeQuery::TYPES[$row->notice_type] ?? $row->notice_type }}</td>
                    <td class="max-w-sm"><p class="line-clamp-2 text-ink-muted">{{ $row->description }}</p></td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $row->added_date > '1000-01-01' ? Carbon::parse($row->added_date)->format('d M Y') : '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <x-ui.button size="sm" variant="secondary" :href="route('notice.show', $row->notice_id)">Open</x-ui.button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-ui.empty-state icon="file-text" title="No notices found">{{ $filtered ? 'Try another filter.' : 'Issued notices appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
