<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Task Management' => route('managements.show', '38'), 'Task types' => null]"
                      title="Task types"
                      description="Kinds of task with the points each was meant to carry. New tasks do not use them yet, as in the old system.">
        <x-ui.button icon="clipboard" wire:click="create">Add task type</x-ui.button>
    </x-ui.page-header>

    <x-ui.table>
        <thead>
            <tr>
                <th scope="col">Task type</th>
                <th scope="col" class="text-right">Accepted points</th>
                <th scope="col" class="text-right">Rejected points</th>
                <th scope="col" class="text-right">Expiry points</th>
                <th scope="col" class="text-right">Tasks</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($types as $type)
                <tr wire:key="tt-{{ $type->id }}">
                    <td class="font-medium text-ink">{{ $type->name }}</td>
                    <td class="text-right tabular-nums">{{ $type->accepted_point ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ $type->rejected_point ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ $type->expiry_point ?? '—' }}</td>
                    <td class="text-right tabular-nums text-ink-muted">{{ $type->uses }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <div class="flex justify-end gap-1">
                            <x-ui.button size="sm" variant="secondary" wire:click="edit({{ $type->id }})">Edit</x-ui.button>
                            <x-ui.button size="sm" variant="danger-outline" wire:click="confirmDelete({{ $type->id }})">Delete</x-ui.button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="clipboard" title="No task types">Task types you add appear here.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    <x-ui.modal name="task-type" :title="$editingId ? 'Edit task type' : 'Add task type'">
        <form wire:submit="save" id="task-type-form" class="grid gap-4">
            <x-ui.field label="Task type" for="tt-name" name="name" required>
                <x-ui.input id="tt-name" name="name" wire:model="name" maxlength="100" />
            </x-ui.field>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.field label="Accepted points" for="tt-acc" name="acceptedPoint">
                    <x-ui.input id="tt-acc" name="acceptedPoint" type="number" step="1" wire:model="acceptedPoint" />
                </x-ui.field>
                <x-ui.field label="Rejected points" for="tt-rej" name="rejectedPoint">
                    <x-ui.input id="tt-rej" name="rejectedPoint" type="number" step="1" wire:model="rejectedPoint" />
                </x-ui.field>
                <x-ui.field label="Expiry points" for="tt-exp" name="expiryPoint">
                    <x-ui.input id="tt-exp" name="expiryPoint" type="number" step="1" wire:model="expiryPoint" />
                </x-ui.field>
            </div>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'task-type')">Cancel</x-ui.button>
            <x-ui.button type="submit" form="task-type-form" wire:loading.attr="disabled" wire:target="save">Save</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.confirm name="task-type-delete" title="Delete this task type?" confirm="Delete" tone="danger" wire:click="delete">
        @if ($pending)
            <strong class="text-ink">{{ $pending->name }}</strong> is removed. A type some task uses is kept.
        @endif
    </x-ui.confirm>
</div>
