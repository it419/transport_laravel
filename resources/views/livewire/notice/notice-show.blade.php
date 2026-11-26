@php
    use App\Queries\Notice\NoticeQuery;
    use App\Support\Name;
    use Illuminate\Support\Carbon;
    $person = fn (?string $name) => trim((string) $name) !== '' ? Name::display($name) : '—';
    $date = fn (?string $d) => $d !== null && $d > '1000-01-01' ? Carbon::parse($d)->format('d M Y') : '—';
    $kinds = ['text' => 'Message', 'document' => 'Document'];
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Issue Notice' => route('managements.show', '34'), 'Issued notices' => route('notice.index'), 'Notice '.$n->notice_id => null]"
                      :title="'Notice to '.($n->person_name ?: '—')"
                      :description="(NoticeQuery::TYPES[$n->notice_type] ?? $n->notice_type).' · '.$date($n->added_date)">
        @if ($canEdit)
            <x-ui.button variant="secondary" icon="wrench" :href="route('notice.edit', $n->notice_id)">Edit</x-ui.button>
        @endif
        @if ($canDelete)
            <x-ui.button variant="secondary" icon="x-circle" x-on:click="$dispatch('open-modal', 'delete-notice')">Delete notice</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <x-ui.card title="Notice" icon="file-text">
                <p class="whitespace-pre-line text-sm leading-relaxed text-ink">{{ $n->description }}</p>
                <dl class="mt-5 grid gap-4 border-t border-line pt-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-subtle">Issued to</dt><dd class="text-ink">{{ $n->staff_type }}: {{ $n->person_name ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">{{ $n->staff_type === 'Vendor' ? 'PAN' : 'Username' }}</dt><dd class="text-ink">{{ $n->person_detail ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">{{ $n->staff_type === 'Vendor' ? 'Academy' : 'Academies' }}</dt><dd class="text-ink">{{ $n->academy_names ?: '—' }}</dd></div>
                    @if ($n->staff_type !== 'Vendor')
                        <div><dt class="text-ink-subtle">Role</dt><dd class="text-ink">{{ $n->role_name ?: '—' }}</dd></div>
                    @endif
                    <div><dt class="text-ink-subtle">Notice type</dt><dd class="text-ink">{{ NoticeQuery::TYPES[$n->notice_type] ?? $n->notice_type }}</dd></div>
                    <div><dt class="text-ink-subtle">Issued by</dt><dd class="text-ink">{{ $person($n->created_by_name) }}, {{ $date($n->added_date) }}</dd></div>
                    <div>
                        <dt class="text-ink-subtle">Document</dt>
                        <dd>
                            @if ($documentHere)
                                <a href="{{ route('notice.document', $n->notice_id) }}" target="_blank" rel="noopener" class="font-medium text-primary-700 hover:underline dark:text-primary-300">Open document</a>
                            @else
                                <span class="text-ink-subtle">{{ trim((string) $n->notice_document) !== '' ? 'File not found' : 'None' }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-ui.card>

            <x-ui.card title="WhatsApp messages" icon="message" info="Every message this notice sent from the new system, and whether the gateway accepted it. The old system kept no record.">
                @if ($messages->isEmpty())
                    <p class="text-sm text-ink-subtle">None recorded (notices issued in the old system kept no record).</p>
                @else
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($messages as $m)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="msg-{{ $m->id }}">
                                <span>{{ $kinds[$m->kind] ?? $m->kind }} <span class="tabular-nums text-ink-subtle">{{ $m->mobile }}</span>
                                    @if (! $m->sent && $m->note)<span class="block text-xs text-ink-subtle">{{ $m->note }}</span>@endif
                                </span>
                                <span class="flex items-center gap-2">
                                    <span class="text-xs tabular-nums text-ink-subtle">{{ Carbon::parse($m->created_at)->format('d M, H:i') }}</span>
                                    @if ($m->sent)
                                        <x-ui.badge tone="success" dot>Sent</x-ui.badge>
                                    @else
                                        <x-ui.badge tone="danger" dot>Not sent</x-ui.badge>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($lastFailed && $canSend)
                    <div class="mt-4 flex justify-end border-t border-line pt-4">
                        <x-ui.button size="sm" icon="message" wire:click="sendAgain" wire:loading.attr="disabled" wire:target="sendAgain">Send again</x-ui.button>
                    </div>
                @endif
            </x-ui.card>
        </div>

        <x-ui.card title="Changes" icon="clipboard" info="Edits and deletion made in the new system: who, when and what changed.">
            @if ($changes->isEmpty())
                <p class="text-sm text-ink-subtle">No changes recorded.</p>
            @else
                <ol class="space-y-4">
                    @foreach ($changes as $c)
                        <li class="text-sm" wire:key="change-{{ $c->id }}">
                            <div class="font-medium text-ink">{{ $c->action === 'deleted' ? 'Deleted' : 'Edited' }}</div>
                            @foreach ((array) json_decode((string) $c->changes, true) as $field => [$old, $new])
                                <div class="text-ink-muted"><span class="text-ink-subtle">{{ $field }}:</span> {{ $old }} → {{ $new }}</div>
                            @endforeach
                            @if ($c->remarks)<p class="whitespace-pre-line text-ink-muted">{{ $c->remarks }}</p>@endif
                            <div class="text-xs text-ink-subtle">{{ $person($c->staff_name) }} · {{ Carbon::parse($c->created_at)->format('d M Y, H:i') }}</div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-ui.card>
    </div>

    @if ($canDelete)
        <x-ui.modal name="delete-notice" title="Delete this notice?" width="max-w-md">
            <p class="text-sm text-ink-muted">It leaves the list (as in the old system). Your name, the time and the reason are recorded.</p>
            <x-ui.field label="Reason" for="remarks" name="remarks" class="mt-3">
                <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="3" maxlength="500" />
            </x-ui.field>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'delete-notice')">Cancel</x-ui.button>
                <x-ui.button variant="danger" wire:click="delete" wire:loading.attr="disabled">Delete</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
