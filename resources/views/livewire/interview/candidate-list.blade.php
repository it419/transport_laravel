<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Interview Management' => null]" title="Interview candidates"
                      description="Candidates interviewed for a role; approve or unapprove them after the interview.">
        <x-ui.button variant="secondary" icon="file-text" :href="route('interview.export', array_filter(['role' => $roleId, 'q' => $search]))">Export CSV</x-ui.button>
        @if ($canAdd)
            <x-ui.button icon="user" :href="route('interview.create')">Add candidate</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table sticky>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search name or mobile…" wire:model.live.debounce.300ms="search" aria-label="Search candidates" /></div>
            <x-ui.select class="w-full sm:w-52" wire:model.live="roleId" placeholder="All roles" :options="$roles" aria-label="Role" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Role</th>
                <x-ui.th sortable :direction="$sort === 'name' ? $dir : null" wire:click="sortBy('name')">Name</x-ui.th>
                <th scope="col">Experience</th>
                <th scope="col">Mobile No</th>
                <x-ui.th sortable :direction="$sort === 'added_date' ? $dir : null" wire:click="sortBy('added_date')">Added</x-ui.th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="candidate-{{ $row->int_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="text-ink-muted">{{ $row->role_name }}</td>
                    <td>
                        <div class="font-medium">{{ \App\Support\Name::display($row->name) }}</div>
                        @if ((int) $row->int_approval_status === 1)
                            <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                        @elseif ((int) $row->int_approval_status === 0)
                            <x-ui.badge tone="neutral" dot>Not approved</x-ui.badge>
                        @endif
                    </td>
                    <td class="text-ink-muted">{{ $row->experience }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $row->mobile_no }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canApprove)
                            <x-ui.button size="sm" variant="secondary" wire:click="openApprove({{ $row->int_id }})">Approve</x-ui.button>
                            <x-ui.button size="sm" variant="ghost" wire:click="openUnapprove({{ $row->int_id }})">Unapprove</x-ui.button>
                        @endif
                        @if ($canView || $canEdit)
                            <x-ui.dropdown>
                                @if ($canView)<x-ui.dropdown-item icon="eye" :href="route('interview.show', $row->int_id)">View</x-ui.dropdown-item>@endif
                                @if ($canEdit)<x-ui.dropdown-item icon="wrench" :href="route('interview.edit', $row->int_id)">Edit</x-ui.dropdown-item>@endif
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="users" title="No candidates found">{{ $search !== '' || $roleId ? 'Try another search or role.' : 'Candidates added here or from the staff app appear in this list.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canApprove)
    <x-ui.modal name="approve-candidate" title="Approve candidate" description="Record the offer for this candidate.">
        <div class="grid gap-4">
            <x-ui.field label="Remarks" for="approve-remarks" name="approveRemarks"><x-ui.textarea id="approve-remarks" name="approveRemarks" wire:model="approveRemarks" maxlength="111" /></x-ui.field>
            <x-ui.field label="Salary" for="approve-salary" name="approveSalary"><x-ui.input id="approve-salary" name="approveSalary" type="number" min="0" wire:model="approveSalary" /></x-ui.field>
            <x-ui.field label="Academy assigned" for="approve-academy" name="approveAcademyId"><x-ui.select id="approve-academy" name="approveAcademyId" wire:model="approveAcademyId" placeholder="Select academy" :options="$academies" /></x-ui.field>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'approve-candidate')">Cancel</x-ui.button>
            <x-ui.button wire:click="saveApprove" wire:loading.attr="disabled" wire:target="saveApprove">Approve</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="unapprove-candidate" title="Unapprove candidate">
        <div class="grid gap-4">
            <x-ui.field label="Unapprove reason" for="unapprove-reason" name="unapproveReason"><x-ui.select id="unapprove-reason" name="unapproveReason" wire:model="unapproveReason" placeholder="Select reason" :options="\App\Services\Interview\InterviewLists::UNAPPROVE_REASONS" /></x-ui.field>
            <x-ui.field label="Remarks" for="unapprove-remarks" name="unapproveRemarks"><x-ui.textarea id="unapprove-remarks" name="unapproveRemarks" wire:model="unapproveRemarks" maxlength="111" /></x-ui.field>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'unapprove-candidate')">Cancel</x-ui.button>
            <x-ui.button wire:click="saveUnapprove" wire:loading.attr="disabled" wire:target="saveUnapprove">Unapprove</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
    @endif
</div>
