@php
    use App\Queries\StaffVan\StaffVanQuery;
    use App\Support\Name;
    use Illuminate\Support\Carbon;
    $approved = (int) $row->staff_approval_status === 1;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Staff in Van Management' => route('managements.show', '25'), 'Staff in Van' => route('staffvan.index'), Name::display($row->emp_name) => null]"
                      :title="Name::display($row->emp_name)"
                      :description="(StaffVanQuery::TYPES[$row->staff_type] ?? $row->staff_type).' staff of '.($row->academy ?: 'an unknown academy').'.'">
        @if ($canEdit)
            <x-ui.button variant="secondary" :href="route('staffvan.edit', $row->staffvan_id)">Edit</x-ui.button>
        @endif
        @if ($canApprove)
            <x-ui.button :variant="$approved ? 'secondary' : 'primary'" icon="check" wire:click="confirmApproval">{{ $approved ? 'Unapprove' : 'Approve' }}</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.card>
        <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="text-ink-subtle">Academy</dt><dd class="mt-0.5 font-medium text-ink">{{ $row->academy ?: '—' }}</dd></div>
            <div><dt class="text-ink-subtle">Staff type</dt><dd class="mt-0.5 font-medium text-ink">{{ StaffVanQuery::TYPES[$row->staff_type] ?? $row->staff_type }}</dd></div>
            <div><dt class="text-ink-subtle">Employee ID</dt><dd class="mt-0.5 font-medium tabular-nums text-ink">{{ $row->employee_id }}</dd></div>
            <div><dt class="text-ink-subtle">Staff name</dt><dd class="mt-0.5 font-medium text-ink">{{ Name::display($row->emp_name) }}</dd></div>
            <div><dt class="text-ink-subtle">Vehicle</dt><dd class="mt-0.5 font-medium tabular-nums text-ink">{{ $row->rc_number ?: '—' }}</dd></div>
            <div><dt class="text-ink-subtle">Stoppage</dt><dd class="mt-0.5 font-medium text-ink">{{ $row->stoppage_name ?: '—' }}</dd></div>
            <div><dt class="text-ink-subtle">Approval</dt><dd class="mt-1">
                @if ($approved)
                    <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                @else
                    <x-ui.badge tone="warning" dot>Not Approved</x-ui.badge>
                @endif
            </dd></div>
            <div><dt class="text-ink-subtle">Added</dt><dd class="mt-0.5 text-ink">{{ $row->added_date > '1000-01-01' ? Carbon::parse($row->added_date)->format('d M Y') : '—' }}{{ trim((string) $row->created_by_name) !== '' ? ' by '.Name::display($row->created_by_name) : '' }}</dd></div>
        </dl>
    </x-ui.card>

    @if ($canApprove)
        <x-ui.confirm name="staffvan-approval" :title="$approved ? 'Unapprove this entry?' : 'Approve this entry?'" :confirm="$approved ? 'Unapprove' : 'Approve'" :tone="$approved ? 'danger' : 'primary'" wire:click="setApproval({{ $approved ? 'false' : 'true' }})">
            {{ $approved ? 'Are you sure you want to unapprove this Staff in Van?' : 'Are you sure you want to approve this Staff in Van?' }}
        </x-ui.confirm>
    @endif
</div>
