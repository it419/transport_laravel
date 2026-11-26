<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Task Management' => route('managements.show', '38'), 'Task points' => null]"
                      title="Task points"
                      description="Active, approved office staff: +100 for each accepted task, -50 for each rejected one, -100 for each not done.">
        <x-ui.button variant="secondary" icon="arrow-up-right" :href="$csv">Export CSV</x-ui.button>
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-56" wire:model.live="role" placeholder="Every role" :options="$roles" aria-label="Role" />
            <x-ui.select class="w-full sm:w-56" wire:model.live="staff" placeholder="Every staff member" :options="$people" aria-label="Staff member" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Staff</th>
                <th scope="col" class="text-right">Total tasks</th>
                <th scope="col" class="text-right">Accepted</th>
                <th scope="col" class="text-right">Rejected</th>
                <th scope="col" class="text-right">Not done</th>
                <th scope="col" class="text-right">Waiting for a decision</th>
                <th scope="col" class="text-right">Points</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="pts-{{ $row->staff_id }}">
                    <td class="font-medium text-ink">{{ trim((string) $row->username) }} ({{ $row->employee_id ?? 'N/A' }})</td>
                    <td class="text-right tabular-nums">{{ $row->total_tasks }}</td>
                    <td class="text-right tabular-nums">{{ $row->approved_tasks }}</td>
                    <td class="text-right tabular-nums">{{ $row->rejected_tasks }}</td>
                    <td class="text-right tabular-nums">{{ $row->not_done_tasks }}</td>
                    <td class="text-right tabular-nums">{{ $row->pending_tasks }}</td>
                    <td @class(['text-right font-semibold tabular-nums', 'text-red-700 dark:text-red-300' => (int) $row->total_points < 0, 'text-emerald-700 dark:text-emerald-300' => (int) $row->total_points > 0])>{{ (int) $row->total_points }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <x-ui.button size="sm" variant="secondary" icon="eye" wire:click="showDetails({{ $row->staff_id }})">View tasks</x-ui.button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="star" title="No points to show">No task of an active, approved office staff member matches these filters.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    <x-ui.modal name="task-details" width="max-w-4xl"
                :title="$details ? 'Tasks of '.($details['username'] ?: 'this staff member') : 'Tasks'"
                :description="$details ? 'Total points: '.$detailsPoints.' (accepted x 100, rejected x -50, not done x -100).' : null">
        @if ($details)
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['approved' => ['Accepted tasks', 'success'], 'rejected' => ['Rejected tasks', 'danger'], 'not_done' => ['Not done tasks', 'warning'], 'pending' => ['Waiting for a decision', 'primary']] as $key => [$label, $tone])
                    <section>
                        <h3 class="mb-2 flex items-center gap-2 text-sm font-semibold text-ink">{{ $label }} <x-ui.badge :tone="$tone">{{ count($details[$key]) }}</x-ui.badge></h3>
                        <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                            @forelse ($details[$key] as $item)
                                @if ($key === 'pending')
                                    <li><a href="{{ route('task.show', $item['task_id']) }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline dark:text-primary-300">{{ $item['description'] ?: 'No description' }}</a></li>
                                @else
                                    <li>{{ $item ?: 'No description' }}</li>
                                @endif
                            @empty
                                <li class="list-none text-ink-subtle">None</li>
                            @endforelse
                        </ul>
                    </section>
                @endforeach
            </div>
        @endif
        <x-slot:footer>
            @if ($detailsFor)
                <x-ui.button variant="secondary" icon="file-text" :href="route('task.points.report', ['staff' => $detailsFor])" target="_blank">Report (print / PDF)</x-ui.button>
                <x-ui.button variant="secondary" icon="file-text" :href="route('task.points.report', ['staff' => $detailsFor, 'only' => 'rejected'])" target="_blank">Rejected &amp; not done (print / PDF)</x-ui.button>
            @endif
            <x-ui.button x-on:click="$dispatch('close-modal', 'task-details')">Close</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
