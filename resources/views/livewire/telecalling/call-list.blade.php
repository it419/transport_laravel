<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Telecalling' => route('managements.show', '23'), ($mine ? 'My calls' : 'Telecalling listing') => null]"
                      :title="$mine ? 'My calls' : 'Telecalling'"
                      :description="$mine ? 'Calls assigned to you. Open one to resolve it with a note; the caller is told on WhatsApp.' : 'Calls logged by the help desk, who they were forwarded to, and whether they are resolved. Only your academies are shown.'">
        @if ($canAdd)
            <x-ui.button icon="phone" :href="route('telecalling.create')">Log a call</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            @if ($all)
                <label class="inline-flex items-center gap-2 text-sm text-ink-muted">
                    <input type="checkbox" wire:model.live="mine" class="rounded border-line-strong">
                    My calls @if ($myOpen > 0)<x-ui.badge tone="warning">{{ $myOpen }} open</x-ui.badge>@endif
                </label>
            @endif
            <x-ui.select class="w-full sm:w-32" wire:model.live="year" placeholder="Any year" :options="$years" aria-label="Year entered" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="month" placeholder="Any month" :options="$months" aria-label="Month entered" />
            <x-ui.select class="w-full sm:w-36" wire:model.live="state" placeholder="Open or resolved" :options="$states" aria-label="State" />
            @if ($all && ! $mine)
                <x-ui.select class="w-full sm:w-52" wire:model.live="assignee" placeholder="Anyone" :options="$assignees" aria-label="Assigned to" />
            @endif
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Ticket</th>
                <th scope="col">Caller</th>
                <th scope="col">Call</th>
                <th scope="col">Assigned to</th>
                <th scope="col">Description</th>
                <th scope="col">Logged</th>
                <th scope="col"><span class="sr-only">Open</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php $resolved = (int) $row->resolve === 1; @endphp
                <tr wire:key="call-{{ $row->call_id }}">
                    <td class="whitespace-nowrap tabular-nums">
                        <a href="{{ route('telecalling.show', $row->call_id) }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">{{ $row->ticket_no }}</a>
                        <div class="mt-1">
                            @if ($resolved)
                                <x-ui.badge tone="success" dot>Resolved</x-ui.badge>
                            @else
                                <x-ui.badge tone="warning" dot>Open</x-ui.badge>
                            @endif
                        </div>
                    </td>
                    <td>
                        <div class="font-medium">{{ $row->caller_name }}</div>
                        <div class="text-xs tabular-nums text-ink-subtle">{{ $row->caller_no }} · {{ \App\Queries\Telecalling\CallQuery::FROM[$row->call_from] ?? $row->call_from }}</div>
                    </td>
                    <td class="whitespace-nowrap">
                        <div>{{ \App\Queries\Telecalling\CallQuery::NATURE[$row->call_nature] ?? $row->call_nature }}</div>
                        @if ($row->call_mode === 'urgent')
                            <x-ui.badge tone="danger">Urgent</x-ui.badge>
                        @else
                            <span class="text-xs text-ink-subtle">{{ \App\Queries\Telecalling\CallQuery::MODE[$row->call_mode] ?? $row->call_mode }}</span>
                        @endif
                    </td>
                    <td>
                        <div>{{ $row->staff_name ?: '—' }}</div>
                        <div class="text-xs text-ink-subtle">{{ $row->role_name ?: '—' }}{{ $row->academy_name ? ' · '.$row->academy_name : '' }}</div>
                    </td>
                    <td class="max-w-xs"><p class="line-clamp-2 text-ink-muted">{{ $row->description }}</p></td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d M Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <x-ui.button size="sm" variant="secondary" :href="route('telecalling.show', $row->call_id)">Open</x-ui.button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="phone" title="No calls found">{{ $year || $month || $state !== '' || $assignee ? 'Try another filter.' : 'Logged calls appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
