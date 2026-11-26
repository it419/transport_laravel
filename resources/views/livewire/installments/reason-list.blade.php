<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Installments Management' => route('managements.show', '37'), 'Advance payments' => route('installments.index'), 'Reasons' => null]"
                      title="Advance reasons"
                      description="The reasons an advance can be given for, by who it is for. A reason an advance uses is kept." />

    <x-ui.with-aside>
        <x-ui.table>
            <thead><tr><th scope="col">For</th><th scope="col">Reason</th><th scope="col" class="text-right">Advances</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($reasons as $r)
                    <tr wire:key="reason-{{ $r->id }}">
                        <td class="whitespace-nowrap">{{ \App\Services\Installments\Reasons::TYPES[$r->type] ?? $r->type }}</td>
                        <td class="font-medium text-ink">{{ $r->reason }}</td>
                        <td class="text-right tabular-nums text-ink-muted">{{ $r->uses }}</td>
                        <td class="w-px whitespace-nowrap text-right"><x-ui.button size="sm" variant="danger-outline" wire:click="confirmDelete({{ $r->id }})">Delete</x-ui.button></td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-ui.empty-state icon="receipt" title="No reasons">Reasons you add appear here.</x-ui.empty-state></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-slot:aside>
            <x-ui.card title="Add a reason" icon="receipt">
                <form wire:submit="add" class="grid gap-3">
                    <x-ui.field label="For" for="type" name="type" required>
                        <x-ui.select id="type" name="type" wire:model="type" placeholder="Staff, vendor or agency" :options="\App\Services\Installments\Reasons::TYPES" />
                    </x-ui.field>
                    <x-ui.field label="Reason" for="reason" name="reason" required>
                        <x-ui.input id="reason" name="reason" wire:model="reason" maxlength="255" />
                    </x-ui.field>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="add">Add reason</x-ui.button>
                </form>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.confirm name="reason-delete" title="Delete this reason?" confirm="Delete" tone="danger" wire:click="delete">
        @if ($pending) <strong class="text-ink">{{ $pending }}</strong> is removed. A reason an advance uses is kept. @endif
    </x-ui.confirm>
</div>
