@php use Illuminate\Support\Carbon; @endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Agency Management' => route('managements.show', '6'), 'Agencies' => route('agency.index'), $agency->agency_name => null]"
                      :title="$agency->agency_name"
                      :description="($agency->agency_type ?? 'Agency').' · added '.($agency->added_date > '1000-01-01' ? Carbon::parse($agency->added_date)->format('d-m-Y') : '—').($agency->creator_name ? ' by '.$agency->creator_name : '')">
        @if ($canApprove)
            @if ((int) $agency->agency_approval_status === 1)
                <x-ui.button variant="secondary" wire:click="confirmApproval(false)">Unapprove</x-ui.button>
            @else
                <x-ui.button icon="check" wire:click="confirmApproval(true)">Approve</x-ui.button>
            @endif
        @endif
        @if ($canEdit)
            <x-ui.button variant="secondary" :href="route('agency.edit', $agency->agency_id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card title="Agency" icon="building">
                <div class="mb-4">
                    @if ((int) $agency->agency_approval_status === 1)
                        <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                    @else
                        <x-ui.badge tone="warning" dot>Not Approved</x-ui.badge>
                    @endif
                </div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (['Agency type' => $agency->agency_type ?? 'NA', 'Mobile number' => $agency->mobile_number, 'GST number' => $agency->gst_number, 'PAN' => $agency->pan_no] as $label => $value)
                        <div>
                            <dt class="text-ink-subtle">{{ $label }}</dt>
                            <dd class="tabular-nums text-ink">{{ $value !== '' && $value !== null ? $value : '—' }}</dd>
                        </div>
                    @endforeach
                    <div class="sm:col-span-2">
                        <dt class="text-ink-subtle">Address</dt>
                        <dd class="whitespace-pre-line text-ink">{{ $agency->address ?: '—' }}</dd>
                    </div>
                </dl>
            </x-ui.card>
            <x-ui.card title="Bank account" icon="receipt">
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (['Bank' => $bankName, 'Branch' => $agency->branch_name, 'Account number' => $agency->account_number, 'IFSC' => $agency->ifsc_code] as $label => $value)
                        <div>
                            <dt class="text-ink-subtle">{{ $label }}</dt>
                            <dd class="tabular-nums text-ink">{{ $value !== '' && $value !== null ? $value : '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>
            <x-ui.card title="Relations with the trust" icon="users">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-ink-subtle">Any relative working in Kalgidhar Trust?</dt>
                        <dd class="text-ink">{{ $agency->any_relative_working ?: '—' }}{{ $agency->any_relative_working === 'Yes' && $agency->yes_any_relative_working !== '' ? ': '.$agency->yes_any_relative_working : '' }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-subtle">Any relative/child studying in Akal Academy?</dt>
                        <dd class="text-ink">{{ $agency->any_child_studying ?: '—' }}{{ $agency->any_child_studying === 'Yes' && $agency->yes_any_child_studying !== '' ? ': '.$agency->yes_any_child_studying : '' }}</dd>
                    </div>
                </dl>
            </x-ui.card>
        </div>
        <x-slot:aside>
            <x-ui.card title="Where it is used" icon="info">
                @if ($uses === [])
                    <p class="text-sm text-ink-muted">No bill, installment, advance deduction or Manual Audit entry uses this agency yet.</p>
                @else
                    <ul class="space-y-1 text-sm">
                        @foreach ($uses as $label => $count)
                            <li class="flex justify-between gap-4"><span class="text-ink-muted">{{ ucfirst($label) }}</span><span class="font-medium tabular-nums text-ink">{{ $count }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    @if ($canApprove)
        <x-ui.confirm name="agency-approval" :title="$pendingApproved ? 'Approve this agency?' : 'Unapprove this agency?'" :confirm="$pendingApproved ? 'Approve' : 'Unapprove'" tone="primary" wire:click="setApproval">
            {{ $pendingApproved ? 'It can then be chosen where only approved agencies are offered, such as Manual Audit.' : 'It is no longer offered where only approved agencies are, such as Manual Audit; bills that use it keep it.' }}
        </x-ui.confirm>
    @endif
</div>
