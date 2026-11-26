@php use Illuminate\Support\Carbon; @endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Installments Management' => route('managements.show', '37'), 'Advance payments' => route('installments.index'), 'Advance #'.$advance->id => null]"
                      :title="'Advance to '.($about['name'] !== '' ? $about['name'] : ucfirst((string) $advance->advance_to))"
                      :description="ucfirst((string) $advance->advance_to).' advance #'.$advance->id.($creator !== '' ? ', added by '.$creator : '').($advance->created_at ? ' on '.Carbon::parse($advance->created_at)->format('d-m-Y') : '').'.'">
        @if ($canDecide)
            @if ((string) $advance->approve === '1')
                <x-ui.button variant="secondary" wire:click="confirmDecision(false)">Unapprove</x-ui.button>
            @else
                <x-ui.button icon="check" wire:click="confirmDecision(true)">Approve</x-ui.button>
            @endif
        @endif
        @if ($canEdit)
            <x-ui.button variant="secondary" :href="route('installments.edit', $advance->id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card title="Advance" icon="receipt">
                <div class="mb-4">@include('livewire.installments.partials.approval', ['approve' => $advance->approve])</div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([
                        'Amount' => 'Rs. '.number_format((float) $advance->advance_amount, 2),
                        'Installments' => $advance->advance_to === 'agency' ? 'Recovered from own-vehicle bills' : (string) $advance->no_of_installments,
                        'Reason' => $about['reason'] ?: '—',
                        $advance->advance_to === 'staff' ? 'Role' : ($advance->advance_to === 'vendor' ? 'Vehicle' : 'Academy') => $advance->advance_to === 'staff' ? ($about['role'] ?: '—') : ($advance->advance_to === 'vendor' ? $about['vehicle'] : ($about['academy'] ?: '—')),
                        'Due date' => $advance->due_date ?: '—',
                        'Approval date' => (string) $advance->approve === '1' && $advance->approval_date > '1000-01-01' ? Carbon::parse($advance->approval_date)->format('d-m-Y') : '—',
                    ] as $label => $value)
                        <div><dt class="text-ink-subtle">{{ $label }}</dt><dd class="tabular-nums text-ink">{{ $value }}</dd></div>
                    @endforeach
                    <div class="sm:col-span-2 lg:col-span-3"><dt class="text-ink-subtle">Remarks</dt><dd class="whitespace-pre-line text-ink">{{ $advance->remarks ?: '—' }}</dd></div>
                    <div>
                        <dt class="text-ink-subtle">Document</dt>
                        <dd>
                            @if (trim((string) $advance->installment_document) !== '')
                                <a href="{{ route('installments.document', $advance->id) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-primary-700 hover:underline dark:text-primary-300"><x-ui.icon name="file-text" class="h-4 w-4" /> Open</a>
                            @else
                                <span class="text-ink-muted">None uploaded</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-ui.card>

            @if ($ledger !== null)
                <x-ui.table>
                    <x-slot:toolbar><h2 class="text-sm font-semibold text-ink">Ledger</h2>
                        <span class="ml-auto text-xs text-ink-subtle">{{ match ($ledger['kind']) { 'agency' => 'Deductions from own-vehicle bills', 'salary' => 'Deductions from net salary', default => 'Installments due so far, one a month after the due date' } }}</span>
                    </x-slot:toolbar>
                    <thead><tr><th scope="col" class="text-right">Amount</th><th scope="col">{{ $ledger['kind'] === 'salary' ? 'Salary month' : ($ledger['kind'] === 'agency' ? 'Bill date' : 'Date') }}</th><th scope="col">{{ $ledger['kind'] === 'agency' ? 'Bill / vehicle' : 'Installment' }}</th></tr></thead>
                    <tbody>
                        @forelse ($ledger['rows'] as $line)
                            <tr>
                                <td class="text-right tabular-nums">{{ number_format($line['amount'], 2) }}</td>
                                <td class="tabular-nums">{{ $line['date'] }}</td>
                                <td class="tabular-nums">{{ $ledger['kind'] === 'agency' ? $line['bill'].' · '.($line['vehicle'] ?: '—') : $line['number'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><x-ui.empty-state icon="receipt" title="No installment yet">Nothing is due or recovered yet.</x-ui.empty-state></td></tr>
                        @endforelse
                    </tbody>
                    @if ($ledger['balance'] !== null)
                        <x-slot:footer><span class="text-sm font-semibold text-ink">Balance: {{ number_format($ledger['balance'], 2) }}</span></x-slot:footer>
                    @endif
                </x-ui.table>
            @endif
        </div>

        <x-slot:aside>
            <x-ui.card title="Recovered" icon="chart">
                @if ($recovery['tracked'])
                    <p class="text-2xl font-semibold tabular-nums text-ink">{{ number_format($recovery['recovered'], 2) }} <span class="text-sm font-normal text-ink-subtle">of {{ number_format($recovery['amount'], 2) }}</span></p>
                    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-surface-muted ring-1 ring-line" aria-hidden="true"><div class="h-full rounded-full bg-gold-500" style="width: {{ $recovery['percent'] }}%"></div></div>
                    <p class="mt-2 text-sm text-ink-muted">{{ $recovery['percent'] }}% · balance {{ number_format($recovery['balance'], 2) }}@if ($recovery['pending'] > 0) · {{ number_format($recovery['pending'], 2) }} on bills waiting for approval @endif</p>
                    @if ($recovery['events'] !== [])
                        <ul class="mt-3 space-y-1 border-t border-line pt-3 text-sm">
                            @foreach ($recovery['events'] as $event)
                                <li class="flex justify-between gap-3"><span class="text-ink-muted">{{ $event['label'] }}</span><span class="tabular-nums text-ink">{{ number_format($event['amount'], 2) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                @else
                    <p class="text-sm text-ink-muted">Approved before automatic salary deduction, so it is recovered by hand on the Staff Deductions page and is not tracked here.</p>
                @endif
            </x-ui.card>
            <x-ui.card title="Emails" icon="message">
                @if ($emails === [])
                    <p class="text-sm text-ink-muted">No email recorded (the old system's emails were not recorded here).</p>
                @else
                    <ul class="space-y-2 text-sm">
                        @foreach ($emails as $mail)
                            <li class="flex items-start justify-between gap-2" wire:key="mail-{{ $mail->id }}">
                                <span><span class="text-ink">{{ $mail->event_type === 'approved' ? 'Approval' : 'New request' }}</span>
                                    <span class="block text-xs text-ink-subtle">{{ Carbon::parse($mail->sent_at)->format('d-m-Y H:i') }}</span></span>
                                @if ($mail->status === 'sent')
                                    <x-ui.badge tone="success" dot>Sent</x-ui.badge>
                                @elseif ($mail->status === 'resent')
                                    <x-ui.badge tone="neutral" dot>Not sent · sent again</x-ui.badge>
                                @elseif ($canResend)
                                    <span class="flex items-center gap-1"><x-ui.badge tone="danger" dot>Not sent</x-ui.badge>
                                        <x-ui.button size="sm" variant="secondary" wire:click="sendAgain({{ $mail->id }})" wire:loading.attr="disabled" wire:target="sendAgain">Send again</x-ui.button></span>
                                @else
                                    <x-ui.badge tone="danger" dot>Not sent</x-ui.badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    @if ($canDecide)
        <x-ui.confirm name="advance-decision" :title="$pendingApprove ? 'Approve this advance?' : 'Unapprove this advance?'" :confirm="$pendingApprove ? 'Approve' : 'Unapprove'" tone="primary" wire:click="decide">
            {{ $pendingApprove
                ? 'Recovery starts'.($advance->advance_to === 'staff' ? ' from this month\'s salary (next month\'s if it is already approved)' : '').'; the approval email goes to the approvers and payments.'
                : ($advance->advance_to === 'agency' ? 'What own-vehicle bills recovered from it is given back to those bills.' : 'It stops being recovered.') }}
        </x-ui.confirm>
    @endif
</div>
