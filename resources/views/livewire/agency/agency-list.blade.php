<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Agency Management' => route('managements.show', '6'), 'Agencies' => null]"
                      title="Agencies"
                      description="Shops, workshops, mechanics and service stations the trust pays, newest first.">
        <x-ui.button variant="secondary" icon="arrow-up-right" :href="$csv">Export CSV</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="building" :href="route('agency.create')">Add agency</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-48" wire:model.live="type" placeholder="Every type" :options="$types" aria-label="Agency type" />
            <x-ui.select class="w-full sm:w-44" wire:model.live="approval" placeholder="Approved or not" :options="['1' => 'Approved', '0' => 'Not approved']" aria-label="Approval" />
            <x-ui.input class="w-full sm:w-64" type="search" wire:model.live.debounce.400ms="keyword" placeholder="Name, mobile, GST, bank…" aria-label="Search agencies" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Agency</th>
                <th scope="col">Type</th>
                <th scope="col">Mobile</th>
                <th scope="col">GST</th>
                <th scope="col">PAN</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="agency-{{ $row->agency_id }}">
                    <td class="min-w-56">
                        <span class="font-medium text-ink">{{ $row->agency_name }}</span>
                        <div class="mt-0.5">
                            @if ((int) $row->agency_approval_status === 1)
                                <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                            @else
                                <x-ui.badge tone="warning" dot>Not Approved</x-ui.badge>
                            @endif
                        </div>
                    </td>
                    <td class="whitespace-nowrap">{{ $row->agency_type ?? 'NA' }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $row->mobile_number }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $row->gst_number }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $row->pan_no }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <div class="flex justify-end gap-1">
                            @if ($canView)
                                <x-ui.button size="sm" variant="secondary" :href="route('agency.show', $row->agency_id)">View</x-ui.button>
                            @endif
                            @if ($canEdit)
                                <x-ui.button size="sm" variant="secondary" :href="route('agency.edit', $row->agency_id)">Edit</x-ui.button>
                            @endif
                            @if ($canApprove && (int) $row->agency_approval_status !== 1)
                                <x-ui.button size="sm" wire:click="confirmApprove({{ $row->agency_id }})">Approve</x-ui.button>
                            @endif
                            @if ($canDelete && (int) $row->agency_approval_status === 0)
                                <x-ui.button size="sm" variant="danger-outline" wire:click="confirmDelete({{ $row->agency_id }})">Delete</x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="building" title="No agencies found">{{ $filtered ? 'Try another type, approval or search.' : 'Agencies you add appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canApprove)
        <x-ui.confirm name="agency-approve" title="Approve this agency?" confirm="Approve" tone="primary" wire:click="approve">
            @if ($approving)
                <strong class="text-ink">{{ $approving->agency_name }}</strong> ({{ $approving->agency_type ?? 'NA' }}, PAN {{ $approving->pan_no ?: '—' }}) becomes approved and can be chosen where only approved agencies are offered, such as Manual Audit.
            @endif
        </x-ui.confirm>
    @endif
    @if ($canDelete)
        <x-ui.confirm name="agency-delete" title="Delete this agency?" confirm="Delete" tone="danger" wire:click="delete">
            @if ($deleting)
                <strong class="text-ink">{{ $deleting->agency_name }}</strong> is removed for good, as in the old system. An agency that bills, installments or Manual Audit use is kept.
            @endif
        </x-ui.confirm>
    @endif
</div>
