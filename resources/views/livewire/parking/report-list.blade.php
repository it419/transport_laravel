@php($stateTones = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'])
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Vehicle Parking' => null, 'Last-parking reports' => null]"
                      :title="$archived ? 'Archived last-parking reports' : 'Last-parking reports'"
                      description="Where drivers say they parked for the night, sent with a photo from the driver app. Approve or reject each one from its page." />

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label)
            <button type="button" data-testid="state-{{ $key }}" wire:click="$set('state', '{{ $state === $key && ! $archived ? '' : $key }}'); $set('archived', false)"
                    @class(['flex flex-col items-stretch justify-start rounded-xl border bg-surface p-4 text-left shadow-card hover:border-line-strong', 'border-primary-500 ring-1 ring-primary-500' => $state === $key && ! $archived, 'border-line' => ! ($state === $key && ! $archived)])>
                <p class="text-sm text-ink-muted"><span @class(['text-2xl font-semibold tabular-nums', 'text-amber-700 dark:text-amber-300' => $key === 'pending' && $counts[$key] > 0, 'text-ink' => ! ($key === 'pending' && $counts[$key] > 0)])>{{ $counts[$key] }}</span> {{ strtolower($label) }}</p>
                <p class="mt-1 text-xs text-ink-subtle">
                    @if ($key === 'pending')
                        {{ $oldestPending ? 'Oldest waiting since '.\Illuminate\Support\Carbon::parse($oldestPending)->format('d-m-Y') : 'Nothing waiting.' }}
                    @else
                        Live reports.
                    @endif
                </p>
            </button>
        @endforeach
        <button type="button" data-testid="archived" wire:click="$set('archived', {{ $archived ? 'false' : 'true' }}); $set('state', '')"
                @class(['flex flex-col items-stretch justify-start rounded-xl border bg-surface p-4 text-left shadow-card hover:border-line-strong', 'border-primary-500 ring-1 ring-primary-500' => $archived, 'border-line' => ! $archived])>
            <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums text-ink">{{ $archivedCount }}</span> archived</p>
            <p class="mt-1 text-xs text-ink-subtle">{{ $archived ? 'Showing the archive. Click to go back.' : 'Removed from the list, kept for the record.' }}</p>
        </button>
    </div>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-48" wire:model.live="vehicleId" placeholder="All vehicles" :options="$vehicles" aria-label="Vehicle" />
            <x-ui.select class="w-full sm:w-52" wire:model.live="academyId" placeholder="All academies" :options="$academies" aria-label="Academy" />
            <x-ui.select class="w-full sm:w-40" wire:model.live="state" placeholder="Any status" :options="$states" aria-label="Status" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Vehicle</th>
                <th scope="col">Parked at</th>
                <th scope="col">Contact nearby</th>
                <th scope="col">Reported</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="rep-{{ $row->park_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td>
                        <a href="{{ route('parking.reports.show', $row->park_id) }}" class="font-medium tabular-nums text-ink hover:underline">{{ $row->rc_number ?? 'N/A' }}</a>
                        <p class="text-xs text-ink-subtle">{{ $row->academy_name ?? '—' }}</p>
                    </td>
                    <td class="text-sm">{{ $row->parking_type_name ?? $row->parking_type }}<p class="text-xs text-ink-subtle">{{ $row->any_other_name ?: '' }}</p></td>
                    <td class="text-sm">{{ $row->nearest_contact_person ?: '—' }}<p class="text-xs tabular-nums text-ink-subtle">{{ $row->nearest_contact_person_number ?: '' }}</p></td>
                    <td class="whitespace-nowrap text-sm tabular-nums">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d-m-Y H:i') }}<p class="text-xs text-ink-subtle">{{ $row->created_by_name ?? '' }}</p></td>
                    <td><x-ui.badge :tone="$stateTones[$row->state]" dot>{{ $states[$row->state] }}</x-ui.badge></td>
                    <td class="w-px whitespace-nowrap text-right">
                        <x-ui.dropdown>
                            <x-ui.dropdown-item icon="eye" :href="route('parking.reports.show', $row->park_id)">View</x-ui.dropdown-item>
                            @if ($canDecide && ! $row->archived)
                                <x-ui.dropdown-item icon="folder" danger wire:click="confirmArchive({{ $row->park_id }})">Archive</x-ui.dropdown-item>
                            @endif
                        </x-ui.dropdown>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="clipboard" title="No reports">
                    {{ $noAcademies ? 'No academies are assigned to you, so there are no reports to show. Ask an admin to add your academies.' : ($state !== '' || $vehicleId || $academyId ? 'No report matches these filters.' : ($archived ? 'Nothing archived.' : 'Reports sent from the driver app appear here.')) }}
                </x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDecide)
        <x-ui.confirm name="report-archive" title="Archive this report?" confirm="Archive" wire:click="archive">
            @if ($pending)
                The report for <strong class="text-ink">{{ $pending->rc_number }}</strong> of {{ \Illuminate\Support\Carbon::parse($pending->added_date)->format('d-m-Y H:i') }} leaves this list and the old system's list; it stays in the archive.
            @endif
        </x-ui.confirm>
    @endif
</div>
