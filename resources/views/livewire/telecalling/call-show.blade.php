@php
    use App\Queries\Telecalling\CallQuery;
    use App\Support\Name;
    use Illuminate\Support\Carbon;
    $person = fn (?string $name) => trim((string) $name) !== '' ? Name::display($name) : '—';
    $recipients = ['caller' => 'Caller', 'assignee' => 'Staff member', 'supervisor' => 'Supervisor'];
    $purposes = ['logged' => 'New call', 'resolved' => 'Resolved', 'reopened' => 'Reopened'];
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Telecalling' => route('managements.show', '23'), 'Telecalling listing' => route('telecalling.index'), 'Ticket '.$c->ticket_no => null]"
                      :title="'Ticket '.$c->ticket_no" :description="$c->caller_name.' · '.Carbon::parse($c->added_date)->format('d M Y')">
        @if ($canEdit)
            <x-ui.button variant="secondary" icon="wrench" :href="route('telecalling.edit', $c->call_id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <x-ui.card title="Call" icon="phone">
                <p class="whitespace-pre-line text-sm leading-relaxed text-ink">{{ $c->description }}</p>
                <dl class="mt-5 grid gap-4 border-t border-line pt-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-subtle">Caller</dt><dd class="text-ink">{{ $c->caller_name }}</dd></div>
                    <div><dt class="text-ink-subtle">Mobile</dt><dd class="tabular-nums text-ink">{{ $c->caller_no }}</dd></div>
                    <div><dt class="text-ink-subtle">Call from</dt><dd class="text-ink">{{ CallQuery::FROM[$c->call_from] ?? $c->call_from }}</dd></div>
                    <div><dt class="text-ink-subtle">Nature</dt><dd class="text-ink">{{ CallQuery::NATURE[$c->call_nature] ?? $c->call_nature }}</dd></div>
                    <div><dt class="text-ink-subtle">Mode</dt><dd class="text-ink">{{ CallQuery::MODE[$c->call_mode] ?? $c->call_mode }}</dd></div>
                    <div><dt class="text-ink-subtle">Academy</dt><dd class="text-ink">{{ $c->academy_name ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Assigned to</dt><dd class="text-ink">{{ $person($c->staff_name) }}{{ $c->staff_mobile ? ' · '.$c->staff_mobile : '' }}</dd></div>
                    <div><dt class="text-ink-subtle">Role</dt><dd class="text-ink">{{ $c->role_name ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Logged by</dt><dd class="text-ink">{{ $person($c->added_by_name) }}</dd></div>
                    @if (trim((string) $c->remarks) !== '')
                        <div class="sm:col-span-3"><dt class="text-ink-subtle">Remarks</dt><dd class="whitespace-pre-line text-ink">{{ $c->remarks }}</dd></div>
                    @endif
                </dl>
            </x-ui.card>

            <x-ui.card title="WhatsApp messages" icon="message" info="Every message this call sent from the new system, and whether the gateway accepted it. The old system kept no record.">
                @if ($messages === [])
                    <p class="text-sm text-ink-subtle">None recorded (calls logged in the old system kept no record).</p>
                @else
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($messages as $m)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="msg-{{ $loop->index }}">
                                <span>{{ $purposes[$m['purpose']] ?? $m['purpose'] }} → {{ $recipients[$m['recipient']] ?? $m['recipient'] }} <span class="tabular-nums text-ink-subtle">{{ $m['mobile'] }}</span></span>
                                <span class="flex items-center gap-2">
                                    <span class="text-xs tabular-nums text-ink-subtle">{{ Carbon::parse($m['at'])->format('d M, H:i') }}</span>
                                    @if ($m['sent'])
                                        <x-ui.badge tone="success" dot>Sent</x-ui.badge>
                                    @else
                                        <x-ui.badge tone="danger" dot>Not sent</x-ui.badge>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>

        <x-ui.card title="Status" icon="shield-check">
            <div class="flex items-center justify-between gap-3">
                @if ($resolved)
                    <x-ui.badge tone="success" dot>Resolved</x-ui.badge>
                @else
                    <x-ui.badge tone="warning" dot>Open</x-ui.badge>
                @endif
                @if ($canResolve)
                    <x-ui.button size="sm" :variant="$resolved ? 'secondary' : 'primary'" x-on:click="$dispatch('open-modal', 'decide-call')">{{ $resolved ? 'Reopen' : 'Resolve call' }}</x-ui.button>
                @endif
            </div>
            @if ($history === [])
                <p class="mt-3 text-sm text-ink-subtle">No resolution recorded yet{{ $resolved ? ' (resolved in the old system, which kept no note)' : '' }}.</p>
            @else
                <ol class="mt-4 space-y-3 border-t border-line pt-3">
                    @foreach ($history as $h)
                        <li class="text-sm" wire:key="res-{{ $loop->index }}">
                            <div class="font-medium text-ink">{{ $h['resolved'] ? 'Resolved' : 'Reopened' }}</div>
                            <p class="whitespace-pre-line text-ink-muted">{{ $h['note'] }}</p>
                            <div class="text-xs text-ink-subtle">{{ $person($h['by']) }} · {{ Carbon::parse($h['at'])->format('d M Y, H:i') }}</div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-ui.card>
    </div>

    @if ($canResolve)
        <x-ui.modal name="decide-call" :title="$resolved ? 'Reopen this call?' : 'Resolve this call?'" width="max-w-md">
            <x-ui.field :label="$resolved ? 'Why is it reopened?' : 'How was it resolved?'" for="note" name="note" required>
                <x-ui.textarea id="note" name="note" wire:model="note" rows="4" maxlength="500" />
            </x-ui.field>
            <p class="mt-2 text-xs text-ink-subtle">Your name and the time are recorded. The caller gets a WhatsApp.</p>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'decide-call')">Cancel</x-ui.button>
                <x-ui.button wire:click="{{ $resolved ? 'reopen' : 'resolve' }}" wire:loading.attr="disabled">{{ $resolved ? 'Reopen' : 'Resolve' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
