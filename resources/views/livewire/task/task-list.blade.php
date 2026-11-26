@php
    use App\Services\Task\TaskAccess;
    use App\Services\Task\TaskMessages;
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Task Management' => route('managements.show', '38'), 'Tasks' => null]"
                      title="Tasks"
                      :description="$managerView ? 'Every task given to staff, newest first, with who has done it and what was decided.' : 'Your tasks, newest first (an inspector also sees their CTS staff\'s tasks).'">
        @if ($canExport)
            <x-ui.button variant="secondary" icon="arrow-up-right" :href="route('task.export')">Export CSV</x-ui.button>
        @endif
        @if ($canAdd)
            <x-ui.button icon="clipboard" :href="route('task.create')">Add task</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-60" wire:model.live="createdBy" placeholder="Created by anyone" :options="$creators" aria-label="Created by" />
            <x-ui.input class="w-full sm:w-56" type="search" wire:model.live.debounce.400ms="taskNo" placeholder="Task number…" aria-label="Task number" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Task</th>
                <th scope="col">Assigned to</th>
                <th scope="col">Task detail</th>
                <th scope="col">Expiry</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="task-{{ $row->id }}-{{ $row->ta_id ?? 0 }}">
                    <td class="whitespace-nowrap">
                        <a href="{{ route('task.show', $row->id) }}" class="font-medium tabular-nums text-ink hover:text-primary-700 hover:underline">{{ $row->task_no }}</a>
                        <div class="mt-0.5 flex flex-wrap gap-1">
                            @include('livewire.task.partials.generation', ['generation' => $row->reassign_generation])
                            @if ((int) $row->is_inspector_task === 1)
                                <x-ui.badge>Inspector task</x-ui.badge>
                            @endif
                        </div>
                    </td>
                    <td class="min-w-48">
                        <div class="text-xs text-ink-subtle">{{ $row->role_name ?: '—' }}</div>
                        <ul class="mt-0.5 space-y-0.5">
                            @if ($managerView)
                                @forelse ($assignees[$row->id] ?? [] as $a)
                                    <li>@include('livewire.task.partials.assignee-status', ['name' => $a->name, 'status' => $a->status, 'approval' => $a->approval])</li>
                                @empty
                                    <li class="text-ink-subtle">—</li>
                                @endforelse
                            @elseif ($row->ta_name !== '')
                                <li>@include('livewire.task.partials.assignee-status', ['name' => $row->ta_name, 'status' => $row->ta_status, 'approval' => $row->ta_approval])</li>
                            @endif
                        </ul>
                    </td>
                    <td class="min-w-64 max-w-md">
                        <p class="line-clamp-3 whitespace-pre-line">{{ $row->description }}</p>
                        @if (TaskMessages::fileName($row->attachment))
                            <a href="{{ route('task.file', $row->id) }}" target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1 text-xs font-medium text-primary-700 hover:underline dark:text-primary-300">
                                <x-ui.icon name="file-text" class="h-3.5 w-3.5" /> Attachment
                            </a>
                        @endif
                    </td>
                    <td class="whitespace-nowrap tabular-nums">
                        @if ($row->expiry_date)
                            {{ Carbon::parse($row->expiry_date)->format('d-m-Y H:i') }}
                            @if (TaskAccess::expired($row->expiry_date))
                                <div><x-ui.badge tone="danger" dot>Expired</x-ui.badge></div>
                            @endif
                        @else
                            <span class="text-ink-muted">Open (no expiry)</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">
                        <span class="tabular-nums text-ink-muted">{{ Carbon::parse($row->created_at)->format('d-m-Y') }}</span>
                        <div class="text-xs text-ink-subtle">{{ $row->creator_name ?: '—' }}</div>
                    </td>
                    <td class="w-px whitespace-nowrap text-right">
                        <div class="flex justify-end gap-1">
                            <x-ui.button size="sm" variant="secondary" :href="route('task.show', $row->id)">View</x-ui.button>
                            @if ($canEdit)
                                <x-ui.button size="sm" variant="secondary" :href="route('task.edit', $row->id)">Edit</x-ui.button>
                            @endif
                            @if ($canReassign($row))
                                <x-ui.button size="sm" variant="secondary" icon="route" wire:click="confirmReassign({{ $row->id }})">Reassign</x-ui.button>
                            @endif
                            @if ($canDelete)
                                <x-ui.button size="sm" variant="danger-outline" wire:click="confirmDelete({{ $row->id }})">Delete</x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="clipboard" title="No tasks found">{{ $filtered ? 'Try another creator or task number.' : 'Tasks given to staff appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    <x-ui.modal name="task-reassign" title="Reassign task" :description="$pending ? 'Task '.$pending->task_no.': to everyone who has not done it or was rejected.' : null">
        @if ($pendingFinal)
            <x-ui.alert tone="warning">
                This will be the <strong>3rd and final</strong> assignment: no expiry date is needed, the task stays open until it is accepted.
                Until then the staff are marked <strong>Absent (Task Not Done)</strong> on the attendance dashboard.
            </x-ui.alert>
        @else
            <x-ui.field label="New expiry date and time" for="newExpiry" name="newExpiry" required>
                <x-ui.input id="newExpiry" type="datetime-local" wire:model="newExpiry" :min="now()->format('Y-m-d\TH:i')" />
            </x-ui.field>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'task-reassign')">Cancel</x-ui.button>
            <x-ui.button wire:click="reassign" wire:loading.attr="disabled" wire:target="reassign">Reassign</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @if ($canDelete)
        <x-ui.confirm name="task-delete" title="Delete this task?" confirm="Delete" tone="danger" wire:click="delete">
            @if ($pending)
                Task <strong class="text-ink">{{ $pending->task_no }}</strong> and everyone's assignment on it are deleted, as in the old system. This cannot be undone.
            @endif
        </x-ui.confirm>
    @endif
</div>
