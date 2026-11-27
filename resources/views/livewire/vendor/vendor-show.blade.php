@php use Illuminate\Support\Carbon; @endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Vendor Management' => route('managements.show', '7'), 'Vendors' => route('vendor.index'), $vendor->vendor_name => null]"
                      :title="$vendor->vendor_name"
                      :description="'Code '.$vendor->vendor_code.' · added '.($vendor->added_date > '1000-01-01' ? Carbon::parse($vendor->added_date)->format('d-m-Y') : '—').($vendor->creator_name ? ' by '.$vendor->creator_name : '')">
        @if ($canApprove && (string) $vendor->status === '1')
            @if ((int) $vendor->vendor_approval_status === 1)
                <x-ui.button variant="secondary" wire:click="confirmApproval(false)">Unapprove</x-ui.button>
            @else
                <x-ui.button icon="check" wire:click="confirmApproval(true)">Approve</x-ui.button>
            @endif
        @endif
        @if ($canAssign && (int) $vendor->vendor_approval_status === 1)
            <x-ui.button variant="secondary" icon="bus" :href="route('vendor.vehicles', $vendor->vendor_id)">Vehicles</x-ui.button>
        @endif
        @if ($canEdit)
            <x-ui.button variant="secondary" :href="route('vendor.edit', $vendor->vendor_id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card title="Vendor" icon="user">
                <div class="mb-4 flex flex-wrap gap-1">
                    @if ((int) $vendor->discontinue_status === 1)
                        <x-ui.badge tone="danger" dot>Discontinued</x-ui.badge>
                    @endif
                    @if ((int) $vendor->vendor_approval_status === 1)
                        <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                    @else
                        <x-ui.badge tone="warning" dot>Not Approved</x-ui.badge>
                    @endif
                    @if ((int) $vendor->pan_verify === 1)
                        <x-ui.badge tone="success" icon="shield-check">PAN verified{{ $vendor->pan_name ? ': '.$vendor->pan_name : '' }}</x-ui.badge>
                    @else
                        <x-ui.badge>PAN not verified</x-ui.badge>
                    @endif
                </div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (['Zone' => $names['zones'][(int) $vendor->zone_id] ?? 'NA', 'Academy' => $names['academies'][(int) $vendor->academy_id] ?? 'NA', 'PAN' => $vendor->pan_no, 'GST number' => $vendor->gst_no, 'Mobile number' => $vendor->mobile_no, 'Vendor code' => $vendor->vendor_code] as $label => $value)
                        <div><dt class="text-ink-subtle">{{ $label }}</dt><dd class="tabular-nums text-ink">{{ $value !== '' && $value !== null ? $value : '—' }}</dd></div>
                    @endforeach
                    <div class="sm:col-span-2 lg:col-span-3"><dt class="text-ink-subtle">Address</dt><dd class="text-ink">{{ $vendor->address ?: '—' }}</dd></div>
                    @if ((int) $vendor->discontinue_status === 1)
                        <div class="sm:col-span-2 lg:col-span-3"><dt class="text-ink-subtle">Why it was discontinued</dt><dd class="text-ink">{{ $vendor->discontinue_remarks ?: '—' }}</dd></div>
                    @endif
                </dl>
            </x-ui.card>
            <x-ui.card title="Bank account" icon="receipt">
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (['Bank' => $bankName, 'Branch' => $vendor->bank_branchname, 'Account number' => $vendor->account_no, 'IFSC' => $vendor->ifsc_code] as $label => $value)
                        <div><dt class="text-ink-subtle">{{ $label }}</dt><dd class="tabular-nums text-ink">{{ $value !== '' && $value !== null ? $value : '—' }}</dd></div>
                    @endforeach
                </dl>
            </x-ui.card>
            <x-ui.card title="Documents and relations" icon="file-text">
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (['account_document' => 'Account document', 'pan_document' => 'PAN document', 'aadhar_document' => 'Aadhaar document', 'anyother_document' => 'Other documents'] as $column => $label)
                        <div>
                            <dt class="text-ink-subtle">{{ $label }}</dt>
                            <dd>
                                @if (trim((string) $vendor->{$column}) !== '')
                                    <a href="{{ route('vendor.document', [$vendor->vendor_id, $column]) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-primary-700 hover:underline dark:text-primary-300"><x-ui.icon name="file-text" class="h-4 w-4" /> Open</a>
                                @else
                                    <span class="text-ink-muted">None uploaded</span>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                    <div class="sm:col-span-2"><dt class="text-ink-subtle">Any relative working in Kalgidhar Trust?</dt><dd class="text-ink">{{ $vendor->any_relative_working ?: '—' }}{{ $vendor->any_relative_working === 'Yes' && $vendor->yes_any_relative_working !== '' ? ': '.$vendor->yes_any_relative_working : '' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-ink-subtle">Any relative/child studying in Akal Academy?</dt><dd class="text-ink">{{ $vendor->any_child_studying ?: '—' }}{{ $vendor->any_child_studying === 'Yes' && $vendor->yes_any_child_studying !== '' ? ': '.$vendor->yes_any_child_studying : '' }}</dd></div>
                </dl>
            </x-ui.card>
        </div>
        <x-slot:aside>
            <x-ui.card title="Vehicles" icon="bus" :meta="count($vehicles)">
                @if ($vehicles === [])
                    <p class="text-sm text-ink-muted">No vehicle is assigned to this vendor.</p>
                @else
                    <ul class="space-y-1 text-sm">
                        @foreach ($vehicles as $v)
                            <li class="tabular-nums text-ink">{{ $v->rc_number }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
            @if ($messages !== [])
                <x-ui.card title="WhatsApp messages" icon="message">
                    <ul class="space-y-2 text-sm">
                        @foreach ($messages as $m)
                            <li class="flex items-start justify-between gap-2" wire:key="vm-{{ $m->id }}">
                                <span>
                                    <span class="text-ink">{{ $m->rc_number ?? 'Vehicle' }} assigned</span>
                                    <span class="block text-xs text-ink-subtle">{{ Carbon::parse($m->created_at)->format('d-m-Y H:i') }} · {{ $m->mobile ?: 'no number' }}</span>
                                </span>
                                @if ($m->sent)
                                    <x-ui.badge tone="success" dot>Sent</x-ui.badge>
                                @elseif ($canAssign)
                                    <x-ui.button size="sm" variant="secondary" wire:click="sendAgain({{ $m->id }})">Send again</x-ui.button>
                                @else
                                    <x-ui.badge tone="danger" dot>Not sent</x-ui.badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
        </x-slot:aside>
    </x-ui.with-aside>

    @if ($canApprove)
        <x-ui.confirm name="vendor-approval" :title="$pendingApproved ? 'Approve this vendor?' : 'Unapprove this vendor?'" :confirm="$pendingApproved ? 'Approve' : 'Unapprove'" tone="primary" wire:click="setApproval">
            {{ $pendingApproved ? 'Vehicles can then be given to it.' : 'No more vehicles can be given to it; the ones it has stay assigned.' }}
        </x-ui.confirm>
    @endif
</div>
