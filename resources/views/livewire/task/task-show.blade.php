@php
    use App\Services\Task\TaskMessages;
    use Illuminate\Support\Carbon;
    $statusText = fn (object $r) => $expired ? 'Expired' : ((int) $r->status === 1 ? 'Completed' : 'Not completed');
    $kinds = ['assigned' => 'Task assigned', 'final' => '3rd and final assignment', 'accepted' => 'Accepted', 'rejected' => 'Rejected'];
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Task Management' => route('managements.show', '38'), 'Tasks' => route('task.index'), $task->task_no => null]"
                      :title="'Task '.$task->task_no"
                      :description="'Given to '.($task->role_name ?: 'staff').' by '.($task->creator_name ?: 'someone').' on '.Carbon::parse($task->created_at)->format('d-m-Y H:i').'.'">
        @if ($canEdit)
            <x-ui.button variant="secondary" :href="route('task.edit', $task->id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card title="Task" icon="clipboard">
                <div class="mb-3 flex flex-wrap gap-1">
                    @include('livewire.task.partials.generation', ['generation' => $task->reassign_generation])
                    @if ((int) $task->is_inspector_task === 1)
                        <x-ui.badge>Inspector task: no points</x-ui.badge>
                    @endif
                    @if ($expired)
                        <x-ui.badge tone="danger" dot>Expired</x-ui.badge>
                    @endif
                </div>
                <p class="whitespace-pre-line text-ink">{{ $task->description }}</p>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-ink-subtle">Expiry</dt>
                        <dd class="tabular-nums text-ink">{{ $task->expiry_date ? Carbon::parse($task->expiry_date)->format('d-m-Y H:i') : 'Open (no expiry)' }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-subtle">Assigned to</dt>
                        <dd class="text-ink">{{ $task->role_name ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-subtle">Attachment</dt>
                        <dd>
                            @if (TaskMessages::fileName($task->attachment))
                                <a href="{{ route('task.file', $task->id) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-primary-700 hover:underline dark:text-primary-300">
                                    <x-ui.icon name="file-text" class="h-4 w-4" /> Open the file
                                </a>
                            @else
                                <span class="text-ink-muted">No attachment uploaded</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-ui.card>

            <x-ui.table>
                <x-slot:toolbar>
                    <h2 class="text-sm font-semibold text-ink">{{ $managerView ? 'Everyone on this task' : 'Assignments' }}</h2>
                    <span class="ml-auto text-xs text-ink-subtle">{{ count($rows) }} {{ \Illuminate\Support\Str::plural('assignment', count($rows)) }}</span>
                </x-slot:toolbar>
                <thead>
                    <tr>
                        <th scope="col">Staff</th>
                        <th scope="col" class="text-right">Points</th>
                        <th scope="col">Status</th>
                        <th scope="col">Remark and proof</th>
                        <th scope="col">Decision</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr wire:key="ta-{{ $r->id }}">
                            <td>
                                <span class="font-medium text-ink">{{ $r->name !== '' ? $r->name : 'Staff #'.$r->staff_id }}</span>{{ $r->academies ? ' ('.$r->academies.')' : '' }}
                                @if ($r->employee_id)
                                    <div class="text-xs tabular-nums text-ink-subtle">{{ $r->employee_id }}</div>
                                @endif
                            </td>
                            <td class="text-right tabular-nums">{{ $r->points ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $statusText($r) }}</td>
                            <td class="min-w-48">
                                @if ($r->description)
                                    <p class="whitespace-pre-line text-sm">{{ $r->description }}</p>
                                @endif
                                @if (TaskMessages::fileName($r->attachment))
                                    <a href="{{ route('task.proof', [$task->id, $r->id]) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-medium text-primary-700 hover:underline dark:text-primary-300">
                                        <x-ui.icon name="file-text" class="h-3.5 w-3.5" /> Proof
                                    </a>
                                @elseif (! $r->description)
                                    <span class="text-ink-subtle">N/A</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if ((int) $r->approval === 1)
                                    <x-ui.badge tone="success" dot>Accepted</x-ui.badge>
                                @elseif ((int) $r->approval === 2)
                                    <x-ui.badge tone="danger" dot>Rejected</x-ui.badge>
                                @elseif ((int) $r->status === 1 && $canDecide)
                                    <div class="flex gap-1">
                                        <x-ui.button size="sm" wire:click="confirmDecision({{ $r->id }}, true)">Accept</x-ui.button>
                                        <x-ui.button size="sm" variant="danger-outline" wire:click="confirmDecision({{ $r->id }}, false)">Reject</x-ui.button>
                                    </div>
                                @elseif ((int) $r->status === 1)
                                    <x-ui.badge tone="warning" dot>Awaiting approval</x-ui.badge>
                                @else
                                    <span class="text-ink-subtle">Not completed yet</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>

            @if ($messages !== null)
                <x-ui.table>
                    <x-slot:toolbar>
                        <h2 class="text-sm font-semibold text-ink">WhatsApp messages</h2>
                        @if (collect($messages)->contains(fn ($m) => (int) $m->status === TaskMessages::WAITING))
                            <x-ui.button class="ml-auto" size="sm" variant="secondary" icon="message" wire:click="sendNow" wire:loading.attr="disabled" wire:target="sendNow">Send now</x-ui.button>
                        @endif
                    </x-slot:toolbar>
                    <thead>
                        <tr>
                            <th scope="col">To</th>
                            <th scope="col">Message</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($messages as $m)
                            <tr wire:key="msg-{{ $m->id }}">
                                <td>
                                    <span class="font-medium text-ink">{{ $m->recipient ?: 'Staff #'.$m->staff_id }}</span>
                                    <div class="text-xs tabular-nums text-ink-subtle">{{ $m->mobile ?: 'no number' }}{{ $m->about_staff_id ? ' · inspector of '.$m->about : '' }}</div>
                                </td>
                                <td class="whitespace-nowrap">{{ $kinds[$m->kind] ?? $m->kind }}</td>
                                <td>
                                    @switch ((int) $m->status)
                                        @case (TaskMessages::SENT)
                                            <x-ui.badge tone="success" dot>Sent</x-ui.badge>
                                            @break
                                        @case (TaskMessages::FAILED)
                                            <x-ui.badge tone="danger" dot>Not sent</x-ui.badge>
                                            @break
                                        @case (TaskMessages::SENDING)
                                            <x-ui.badge tone="primary" dot>Sending</x-ui.badge>
                                            @break
                                        @default
                                            <x-ui.badge tone="warning" dot>Waiting to be sent</x-ui.badge>
                                    @endswitch
                                    @if ($m->note)
                                        <div class="mt-0.5 text-xs text-ink-subtle">{{ $m->note }}</div>
                                    @endif
                                    @if ($m->sent_at && (int) $m->status === TaskMessages::SENT)
                                        <div class="mt-0.5 text-xs tabular-nums text-ink-subtle">{{ Carbon::parse($m->sent_at)->format('d-m-Y H:i') }}</div>
                                    @endif
                                </td>
                                <td class="w-px whitespace-nowrap text-right">
                                    @if ((int) $m->status === TaskMessages::FAILED)
                                        <x-ui.button size="sm" variant="secondary" wire:click="sendAgain({{ $m->id }})" wire:loading.attr="disabled" wire:target="sendAgain">Send again</x-ui.button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><x-ui.empty-state icon="message" title="No messages recorded">Messages sent by the old system were not recorded.</x-ui.empty-state></td></tr>
                        @endforelse
                    </tbody>
                </x-ui.table>
            @endif
        </div>

        <x-slot:aside>
            @if ($mine)
                <x-ui.card title="Your assignment" icon="user">
                    <p class="text-sm text-ink">{{ $expired ? 'Expired' : ((int) $mine->status === 1 ? 'Completed' : 'Not completed').' ('.match ((int) $mine->approval) { 1 => 'Approved', 2 => 'Rejected', default => 'Approval needed' }.')' }}</p>
                    <p class="mt-1 text-sm text-ink-muted">Points: <span class="tabular-nums">{{ $mine->points ?? '—' }}</span></p>
                    @if ($canComplete)
                        <x-ui.button class="mt-4 w-full" icon="check" wire:click="openComplete">{{ (int) $mine->status === 1 ? 'Send the proof again' : 'Mark complete' }}</x-ui.button>
                    @endif
                </x-ui.card>
            @endif
            <x-ui.card title="How it works" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>Staff mark their task complete with a remark and proof before the expiry.</li>
                    <li>{{ (int) $task->is_inspector_task === 1 ? 'The inspector who gave it' : 'A manager' }} then accepts (+100) or rejects it, with a remark.</li>
                    <li>An expired task can be reassigned from the list to whoever has not done it, up to a 3rd and final time.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.modal name="task-complete" title="Mark this task complete" description="Your remark and proof go to the manager who checks it.">
        <div class="grid gap-4">
            <x-ui.field label="Remark" for="completion" name="completion" required>
                <x-ui.textarea id="completion" name="completion" wire:model="completion" rows="3" maxlength="5000" />
            </x-ui.field>
            <x-ui.field label="Proof" for="proof" name="proof" required>
                <x-ui.file-drop id="proof" model="proof" accept=".jpg,.jpeg,.png,.gif,.pdf,.mp4" :hint="'A photo, PDF or MP4 video, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
            </x-ui.field>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'task-complete')">Cancel</x-ui.button>
            <x-ui.button wire:click="complete" wire:loading.attr="disabled" wire:target="complete,proof">Complete</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="task-decide" :title="$pendingAccept ? 'Accept this task?' : 'Reject this task?'"
                :description="$pending ? ($pending->name !== '' ? $pending->name : 'Staff #'.$pending->staff_id).': '.($pendingAccept ? '+100 points.' : 'counts -50 on the points page.') : null">
        <x-ui.field label="Remark" for="remark" name="remark" required hint="Sent to the staff member on WhatsApp.">
            <x-ui.textarea id="remark" name="remark" wire:model="remark" rows="3" maxlength="2000" />
        </x-ui.field>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'task-decide')">Cancel</x-ui.button>
            <x-ui.button :variant="$pendingAccept ? 'primary' : 'danger'" wire:click="decide" wire:loading.attr="disabled" wire:target="decide">{{ $pendingAccept ? 'Accept' : 'Reject' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
