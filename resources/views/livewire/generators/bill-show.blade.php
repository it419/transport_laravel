@php($day = fn ($d) => $d && ! str_starts_with((string) $d, '0000') ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '—')
@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Generator Management' => route('managements.show', '43'), 'Bills' => route('generators.bills.index'), $b->bill_number => null]"
                      :title="'Bill '.$b->bill_number"
                      :description="$about['work'].($about['subWork'] !== '' ? ' · '.$about['subWork'] : '').' · generator '.$about['engine'].' · '.$b->academy.' · '.$day($b->bill_date)">
        @if ($canInspect)
            @if ((int) $b->approved_by_inspactor !== 1)
                <x-ui.button icon="check" wire:click="confirmInspector(true)">Approve as inspector</x-ui.button>
            @elseif ((int) $b->approved_by_maintenance !== 1)
                <x-ui.button variant="secondary" wire:click="confirmInspector(false)">Take back inspector approval</x-ui.button>
            @endif
        @endif
        @if ($canMaintain && (int) $b->approved_by_inspactor === 1)
            @if ((int) $b->approved_by_maintenance !== 1)
                <x-ui.button icon="check" wire:click="confirmMaintenance(true)">Approve for maintenance</x-ui.button>
            @endif
            @if ((int) $b->approved_by_maintenance === 0)
                <x-ui.button variant="danger-outline" wire:click="confirmMaintenance(false)">Reject</x-ui.button>
            @endif
        @endif
        @if ($canEdit)
            <x-ui.button variant="secondary" icon="wrench" :href="route('generators.bills.edit', $b->id)">Edit</x-ui.button>
        @endif
        @if ($canDelete)
            <x-ui.button variant="danger-outline" wire:click="confirmDelete">Delete</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card title="Bill" icon="receipt">
                <div class="mb-4">@include('livewire.generators.partials.approval', ['bill' => $b])</div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (['Agency' => $about['agency'], 'Estimate title' => $b->estimate_title ?: '—', 'Payment mode' => $b->payment_mode ? ucfirst($b->payment_mode) : '—',
                        'Meter reading' => ((int) $b->last_meter_reading ?: '—').' → '.((int) $b->meter_reading ?: '—'), 'Expense in this work type' => (float) $b->total_expense_in_this_work_type ? number_format((float) $b->total_expense_in_this_work_type, 2) : '—',
                        'Expense on the generator' => (float) $b->total_expense_on_generator ? number_format((float) $b->total_expense_on_generator, 2) : '—'] as $label => $value)
                        <div><dt class="text-ink-subtle">{{ $label }}</dt><dd class="tabular-nums text-ink">{{ $value }}</dd></div>
                    @endforeach
                    @if (trim((string) $b->description) !== '')
                        <div class="sm:col-span-2 lg:col-span-3"><dt class="text-ink-subtle">Maintenance remarks</dt><dd class="text-ink">{{ $b->description }}</dd></div>
                    @endif
                </dl>
            </x-ui.card>

            <x-ui.table>
                <x-slot:toolbar><h2 class="text-sm font-semibold text-ink">Lines</h2>
                    <span class="ml-auto text-sm text-ink-muted">Total <span class="font-semibold tabular-nums text-ink">Rs. {{ number_format((float) $b->total_amount, 2) }}</span></span></x-slot:toolbar>
                <thead><tr><th scope="col">Material</th><th scope="col" class="text-right">Quantity</th><th scope="col" class="text-right">Rate</th><th scope="col" class="text-right">Amount</th><th scope="col">Remarks</th></tr></thead>
                <tbody>
                    @forelse ($lines as $l)
                        <tr>
                            <td class="font-medium">{{ $l['material'] }}<span class="block text-xs text-ink-subtle">{{ $l['type'] }}</span></td>
                            <td class="text-right tabular-nums">{{ $n($l['quantity']) }} <span class="text-xs text-ink-subtle">{{ $l['unit'] }}</span></td>
                            <td class="text-right tabular-nums text-ink-muted">{{ number_format($l['rate'], 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($l['amount'], 2) }}</td>
                            <td class="text-ink-muted">{{ $l['remarks'] ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state icon="receipt" title="No lines">This bill was saved without lines.</x-ui.empty-state></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </div>

        <x-slot:aside>
            <x-ui.card title="Approvals" icon="shield-check">
                <ol class="space-y-2 text-sm">
                    <li><span class="text-ink">1. Inspector</span>
                        <span class="block text-xs text-ink-subtle">{{ (int) $b->approved_by_inspactor === 1 ? 'Approved'.($inspectorName !== '' ? ' by '.$inspectorName : '').($b->ins_app_dates ? ' on '.\Illuminate\Support\Carbon::parse($b->ins_app_dates)->format('d-m-Y H:i') : '') : 'Waiting' }}</span></li>
                    <li><span class="text-ink">2. Maintenance</span>
                        <span class="block text-xs text-ink-subtle">{{ match ((int) $b->approved_by_maintenance) { 1 => 'Approved'.($b->approved_by_maintanence_date ? ' on '.\Illuminate\Support\Carbon::parse($b->approved_by_maintanence_date)->format('d-m-Y H:i') : ''), 2 => 'Rejected', default => (int) $b->approved_by_inspactor === 1 ? 'Waiting' : 'After the inspector' } }}</span></li>
                </ol>
                @if ($history->isNotEmpty())
                    <ul class="mt-3 space-y-1 border-t border-line pt-3 text-xs text-ink-muted">
                        @foreach ($history as $h)
                            <li>{{ \Illuminate\Support\Carbon::parse($h->created_at)->format('d-m-Y H:i') }} · {{ ucfirst($h->step) }} {{ $h->decision }}{{ $h->by_name !== '' ? ' by '.$h->by_name : '' }}@if ($h->remarks): “{{ $h->remarks }}”@endif</li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
            <x-ui.card title="Documents" icon="file-text">
                @php($docs = array_filter(['bill_copy' => 'Bill copy', 'log_book_copy' => 'Log book copy', 'anyother_document' => 'Any other document'], fn ($l, $k) => trim((string) $b->{$k}) !== '', ARRAY_FILTER_USE_BOTH))
                @forelse ($docs as $kind => $label)
                    <a href="{{ route('generators.bills.document', [$b->id, $kind]) }}" target="_blank" rel="noopener" class="flex items-center gap-2 text-sm font-medium text-primary-700 hover:underline dark:text-primary-300"><x-ui.icon name="file-text" class="h-4 w-4" />{{ $label }}</a>
                @empty
                    <p class="text-sm text-ink-muted">None uploaded.</p>
                @endforelse
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.modal name="bill-decision" :title="match (true) { $pendingStep === 'inspector' && $pendingApprove => 'Approve this bill as inspector?', $pendingStep === 'inspector' => 'Take back the inspector\'s approval?', $pendingApprove => 'Approve this bill for maintenance?', default => 'Reject this bill?' }" width="max-w-md">
        <p class="text-sm text-ink-muted">{{ match (true) {
            $pendingStep === 'inspector' && $pendingApprove => 'Once approved, the bill can no longer be changed; it then waits for maintenance.',
            $pendingStep === 'inspector' => 'The bill can be changed again and waits for the inspector.',
            $pendingApprove => 'The bill is approved for payment.',
            default => 'The bill is marked rejected; say why below.',
        } }}</p>
        @if ($pendingStep === 'maintenance')
            <x-ui.field label="Remarks" for="remarks" name="remarks" :required="! $pendingApprove" class="mt-3">
                <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="3" maxlength="111" />
            </x-ui.field>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'bill-decision')">Cancel</x-ui.button>
            <x-ui.button :variant="$pendingStep === 'maintenance' && ! $pendingApprove ? 'danger' : 'primary'" wire:click="decide" wire:loading.attr="disabled" wire:target="decide">
                {{ match (true) { $pendingStep === 'inspector' && $pendingApprove => 'Approve', $pendingStep === 'inspector' => 'Take back', $pendingApprove => 'Approve', default => 'Reject' } }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @if ($canDelete)
        <x-ui.confirm name="bill-delete" title="Delete this bill?" confirm="Delete" tone="danger" wire:click="delete">
            Bill <strong class="text-ink">{{ $b->bill_number }}</strong> is removed from the lists, as in the old system.
        </x-ui.confirm>
    @endif
</div>
