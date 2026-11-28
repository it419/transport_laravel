@php($active = $status === 'active')
@php($Q = \App\Queries\Driver\DriverQuery::class)
@php($A = \App\Livewire\Driver\DriverAccess::class)
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Driver Management' => route('managements.show', '1'), ($active ? 'Drivers' : 'Discontinued') => null]"
                      :title="$active ? 'Contract drivers' : 'Discontinued drivers'"
                      :description="$active ? 'Active drivers of your academies, the contract vehicle each is really on, and whose transport licence has run out.' : 'Drivers who left, with the reason; continue one to bring him back for approval.'">
        @if ($active)
            <x-ui.button variant="secondary" :href="route('driver.discontinued')">Discontinued</x-ui.button>
        @else
            <x-ui.button variant="secondary" :href="route('driver.index')">Active drivers</x-ui.button>
        @endif
        @if ($canAssign)
            <x-ui.button variant="secondary" icon="bus" :href="route('driver.assign')">Assign</x-ui.button>
        @endif
        @if ($canTrust)
            <x-ui.button variant="secondary" icon="bus" :href="route('driver.assign-trust')">Trust drivers</x-ui.button>
        @endif
        @if ($canCsv)
            <x-ui.button variant="secondary" icon="file-text" :href="route('driver.export', $exportQuery)">CSV</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="user" :href="route('driver.create')">Add driver</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ($isAdmin)
        <p class="text-xs text-ink-subtle">Record fixes (admins):
            <a href="{{ route('driver.fix-flags') }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">assigned flags</a> ·
            <a href="{{ route('driver.settle') }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">settle fuel transactions</a></p>
    @endif

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Name, licence or mobile…" wire:model.live.debounce.300ms="search" aria-label="Search name, licence or mobile" /></div>
            @if (count($academies) > 1)
                <x-ui.select class="w-full sm:w-48" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            @endif
            <x-ui.select class="w-full sm:w-40" wire:model.live="approval" placeholder="Any approval" :options="['1' => 'Approved', '0' => 'Not approved']" aria-label="Approval" />
            @if ($active)
                <x-ui.select class="w-full sm:w-40" wire:model.live="assigned" placeholder="On a vehicle or not" :options="['yes' => 'On a vehicle', 'no' => 'On no vehicle']" aria-label="On a vehicle" />
            @endif
            <x-ui.select class="w-full sm:w-52" wire:model.live="licence" placeholder="Any licence validity" :options="\App\Livewire\Driver\DriverList::LICENCE_FILTERS" aria-label="Licence validity" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Driver</th>
                <th scope="col">Academy</th>
                <th scope="col">Licence · mobile</th>
                <th scope="col">{{ $active ? 'Vehicle' : 'Left' }}</th>
                <th scope="col">Approval</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $d)
                @php($approved = (int) $d->driver_approval_status === 1)
                @php($deleted = (int) $d->is_deleted === 1)
                @php($state = $Q::licenceState($d->transport_doe))
                @php($canContinueThis = ! $active && $A::canContinueDriver($d))
                <tr wire:key="driver-{{ $d->driver_id }}">
                    <td class="font-medium">
                        @if ($canView)<a href="{{ route('driver.show', $d->driver_id) }}" class="hover:underline">{{ $d->name ?: 'No name' }}</a>@else{{ $d->name ?: 'No name' }}@endif
                        <span class="block text-xs text-ink-subtle">{{ $d->father_or_husband_name ? 'son of '.$d->father_or_husband_name : '' }}</span>
                    </td>
                    <td class="text-ink-muted">{{ $d->academy ?? 'NA' }}<span class="block text-xs text-ink-subtle">{{ $d->zone ?? '' }}</span></td>
                    <td class="tabular-nums text-ink-muted">
                        {{ $d->license_number ?: '—' }}
                        @if ($state === 'expired')
                            <x-ui.badge tone="danger">Expired</x-ui.badge>
                        @elseif ($state === 'soon')
                            <x-ui.badge tone="warning">Ends soon</x-ui.badge>
                        @endif
                        <span class="block text-xs">{{ $d->contact_number ?: '' }}</span>
                    </td>
                    <td>
                        @if ($active)
                            {{ $d->rc_number ?? 'On no vehicle' }}
                        @else
                            <span class="text-ink">{{ $d->discontinue_reason ?: 'No reason recorded' }}</span>
                            <span class="block text-xs tabular-nums text-ink-subtle">{{ $d->discontinue_date && ! str_starts_with((string) $d->discontinue_date, '0000') ? \Illuminate\Support\Carbon::parse($d->discontinue_date)->format('d-m-Y') : '' }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($deleted)
                            <x-ui.badge tone="danger" dot>Deleted</x-ui.badge>
                        @else
                            <x-ui.badge :tone="$approved ? 'success' : 'warning'" dot>{{ $Q::approvalLabel($d->driver_approval_status) }}</x-ui.badge>
                        @endif
                    </td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canView || (! $deleted && ($canEdit || ($active && $canDiscontinue) || (! $approved && $canDelete) || $canContinueThis)))
                            <x-ui.dropdown>
                                @if ($canView)<x-ui.dropdown-item icon="eye" :href="route('driver.show', $d->driver_id)">Open</x-ui.dropdown-item>@endif
                                @unless ($deleted)
                                    @if ($canEdit)<x-ui.dropdown-item icon="wrench" :href="route('driver.edit', $d->driver_id)">Edit</x-ui.dropdown-item>@endif
                                    @if ($canContinueThis)<x-ui.dropdown-item icon="arrow-right" :href="route('driver.continue', $d->driver_id)">Continue</x-ui.dropdown-item>@endif
                                    @if ($active && $canDiscontinue)<x-ui.dropdown-item icon="x-circle" wire:click="confirmDiscontinue({{ $d->driver_id }})">Discontinue</x-ui.dropdown-item>@endif
                                    @if (! $approved && $canDelete)<x-ui.dropdown-item icon="x" danger wire:click="confirmDelete({{ $d->driver_id }})">Delete</x-ui.dropdown-item>@endif
                                @endunless
                            </x-ui.dropdown>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="users" :title="$active ? 'No drivers found' : 'No discontinued drivers'">{{ $academy || $approval !== '' || $assigned !== '' || $licence !== '' || trim($search) !== '' ? 'Try another search or filter.' : 'Drivers of your academies appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canDiscontinue && $active)
        <x-ui.modal name="driver-discontinue" title="Discontinue this driver?" width="max-w-md">
            <div class="space-y-3">
                @if ($pending)<p class="text-sm text-ink-muted"><strong class="text-ink">{{ $pending->name }}</strong> leaves the active list. He stays on his vehicle until he is continued or someone else is put on it, as in the old system.</p>@endif
                <x-ui.field label="Reason" for="reason" name="reason" required>
                    <x-ui.textarea id="reason" name="reason" wire:model="reason" rows="3" maxlength="100" />
                </x-ui.field>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'driver-discontinue')">Cancel</x-ui.button>
                <x-ui.button variant="danger" wire:click="discontinue" wire:loading.attr="disabled" wire:target="discontinue">Discontinue</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
    @if ($canDelete)
        <x-ui.modal name="driver-delete" title="Delete this driver?" width="max-w-md">
            <div class="space-y-3">
                @if ($pending)<p class="text-sm text-ink-muted"><strong class="text-ink">{{ $pending->name }}</strong> is marked deleted with your remark; nothing is removed. Any vehicle he is on is freed.</p>@endif
                <x-ui.field label="Remark" for="remark" name="remark" required>
                    <x-ui.textarea id="remark" name="remark" wire:model="remark" rows="3" maxlength="255" />
                </x-ui.field>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'driver-delete')">Cancel</x-ui.button>
                <x-ui.button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">Delete</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
