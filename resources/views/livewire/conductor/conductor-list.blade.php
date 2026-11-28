@php($active = $status === 'active')
@php($Q = \App\Queries\Conductor\ConductorQuery::class)
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Conductor Management' => route('managements.show', '2'), ($active ? 'Conductors' : 'Discontinued') => null]"
                      :title="$active ? 'Contract conductors' : 'Discontinued conductors'"
                      :description="$active ? 'Active conductors of your academies and the contract vehicle each is really on.' : 'Conductors who left, with the reason; continue one to bring him back for approval.'">
        @if ($active)
            <x-ui.button variant="secondary" :href="route('conductor.discontinued')">Discontinued</x-ui.button>
        @else
            <x-ui.button variant="secondary" :href="route('conductor.index')">Active conductors</x-ui.button>
        @endif
        @if ($canAssign)
            <x-ui.button variant="secondary" icon="bus" :href="route('conductor.assign')">Assign</x-ui.button>
        @endif
        @if ($canCsv)
            <x-ui.button variant="secondary" icon="file-text" :href="route('conductor.export', $exportQuery)">CSV</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="user" :href="route('conductor.create')">Add conductor</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Name, Aadhaar or mobile…" wire:model.live.debounce.300ms="search" aria-label="Search name, Aadhaar or mobile" /></div>
            @if (count($academies) > 1)
                <x-ui.select class="w-full sm:w-48" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            @endif
            <x-ui.select class="w-full sm:w-40" wire:model.live="approval" placeholder="Any approval" :options="['1' => 'Approved', '0' => 'Not approved']" aria-label="Approval" />
            @if ($active)
                <x-ui.select class="w-full sm:w-40" wire:model.live="assigned" placeholder="On a vehicle or not" :options="['yes' => 'On a vehicle', 'no' => 'On no vehicle']" aria-label="On a vehicle" />
            @endif
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Conductor</th>
                <th scope="col">Academy</th>
                <th scope="col">Aadhaar · mobile</th>
                <th scope="col">{{ $active ? 'Vehicle' : 'Left' }}</th>
                <th scope="col">Approval</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $c)
                @php($approved = (int) $c->conductor_approval_status === 1)
                @php($deleted = (int) $c->is_deleted === 1)
                <tr wire:key="conductor-{{ $c->conductor_id }}">
                    <td class="font-medium">
                        @if ($canView)<a href="{{ route('conductor.show', $c->conductor_id) }}" class="hover:underline">{{ $c->conductor_name ?: 'No name' }}</a>@else{{ $c->conductor_name ?: 'No name' }}@endif
                        <span class="block text-xs text-ink-subtle">{{ $c->conductor_father_name ? 'son of '.$c->conductor_father_name : '' }}{{ $c->conductor_age ? ' · '.$c->conductor_age.' yrs' : '' }}</span>
                    </td>
                    <td class="text-ink-muted">{{ $c->academy ?? 'NA' }}<span class="block text-xs text-ink-subtle">{{ $c->zone ?? '' }}</span></td>
                    <td class="tabular-nums text-ink-muted">{{ $c->conductor_adhaar_number ?: '—' }}<span class="block text-xs">{{ $c->conductor_mobile_number ?: '' }}</span></td>
                    <td>
                        @if ($active)
                            {{ $c->rc_number ?? 'On no vehicle' }}
                        @else
                            <span class="text-ink">{{ $c->discontinue_reason ?: 'No reason recorded' }}</span>
                            <span class="block text-xs tabular-nums text-ink-subtle">{{ $c->discontinue_date && ! str_starts_with((string) $c->discontinue_date, '0000') ? \Illuminate\Support\Carbon::parse($c->discontinue_date)->format('d-m-Y') : '' }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($deleted)
                            <x-ui.badge tone="danger" dot>Deleted</x-ui.badge>
                        @else
                            <x-ui.badge :tone="$approved ? 'success' : 'warning'" dot>{{ $Q::approvalLabel($c->conductor_approval_status) }}</x-ui.badge>
                        @endif
                    </td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canView || (! $deleted && ($canEdit || ($active && $canDiscontinue) || (! $approved && $canDelete) || (! $active && $canContinue))))
                            <x-ui.dropdown>
                                @if ($canView)<x-ui.dropdown-item icon="eye" :href="route('conductor.show', $c->conductor_id)">Open</x-ui.dropdown-item>@endif
                                @unless ($deleted)
                                    @if ($canEdit)<x-ui.dropdown-item icon="wrench" :href="route('conductor.edit', $c->conductor_id)">Edit</x-ui.dropdown-item>@endif
                                    @if (! $active && $canContinue)<x-ui.dropdown-item icon="arrow-right" :href="route('conductor.continue', $c->conductor_id)">Continue</x-ui.dropdown-item>@endif
                                    @if ($active && $canDiscontinue)<x-ui.dropdown-item icon="x-circle" wire:click="confirmDiscontinue({{ $c->conductor_id }})">Discontinue</x-ui.dropdown-item>@endif
                                    @if (! $approved && $canDelete)<x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $c->conductor_id }})">Delete</x-ui.dropdown-item>@endif
                                @endunless
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="users" :title="$active ? 'No conductors found' : 'No discontinued conductors'">{{ $academy || $approval !== '' || $assigned !== '' || trim($search) !== '' ? 'Try another search or filter.' : 'Conductors of your academies appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDiscontinue && $active)
        <x-ui.modal name="conductor-discontinue" title="Discontinue this conductor?" width="max-w-md">
            <div class="space-y-3">
                @if ($pending)<p class="text-sm text-ink-muted"><strong class="text-ink">{{ $pending->conductor_name }}</strong> leaves the active list. He stays on his vehicle until he is continued or someone else is put on it, as in the old system.</p>@endif
                <x-ui.field label="Reason" for="reason" name="reason" required>
                    <x-ui.textarea id="reason" name="reason" wire:model="reason" rows="3" maxlength="100" />
                </x-ui.field>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'conductor-discontinue')">Cancel</x-ui.button>
                <x-ui.button variant="danger" wire:click="discontinue" wire:loading.attr="disabled" wire:target="discontinue">Discontinue</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
    @if ($canDelete)
        <x-ui.modal name="conductor-delete" title="Delete this conductor?" width="max-w-md">
            <div class="space-y-3">
                @if ($pending)<p class="text-sm text-ink-muted"><strong class="text-ink">{{ $pending->conductor_name }}</strong> is marked deleted with your remark; nothing is removed. Any vehicle he is on is freed.</p>@endif
                <x-ui.field label="Remark" for="remark" name="remark" required>
                    <x-ui.textarea id="remark" name="remark" wire:model="remark" rows="3" maxlength="255" />
                </x-ui.field>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'conductor-delete')">Cancel</x-ui.button>
                <x-ui.button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">Delete</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
