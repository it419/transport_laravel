<div class="space-y-5">
    <x-ui.page-header banner icon="shield-check"
                      :breadcrumbs="['Office' => null, 'Software Management' => route('managements.show', '46'), 'Roles' => route('software.roles.index'), ($id ? 'Edit' : 'Add') => null]"
                      :title="$id ? 'Edit role' : 'Add role'"
                      description="Staff get their pages through their role. Give the role its pages on the menu permissions after saving." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                <x-ui.field label="Role name" for="name" name="name" required hint="The same name is refused in any mix of capitals.">
                    <x-ui.input id="name" name="name" wire:model.live.debounce.300ms="name" maxlength="100" autocomplete="off" />
                </x-ui.field>
                @if ($id)
                    <x-ui.field label="Slug" for="slug" name="slug" hint="Fixed: permissions are matched on it.">
                        <x-ui.input id="slug" :value="$slug" readonly disabled class="font-mono" />
                    </x-ui.field>
                @else
                    <x-ui.field label="Slug" for="slug" name="slug" required hint="Made from the name; lower-case letters, digits and _ only. It cannot be changed after saving.">
                        <x-ui.input id="slug" name="slug" wire:model.live.debounce.300ms="slug" maxlength="100" autocomplete="off" class="font-mono" />
                    </x-ui.field>
                @endif
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('software.roles.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $id ? 'Save changes' : 'Save role' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            @if ($id)
                <x-ui.card title="Who has this role" icon="users">
                    <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ number_format($staffCount) }}</span> active staff</p>
                    <p class="mt-3 text-sm text-ink-muted">Renaming changes only the name they see. Their pages stay the same: those follow the slug <code class="rounded bg-surface-muted px-1 text-xs">{{ $slug }}</code> and the role's menu permissions.</p>
                </x-ui.card>
            @else
                <x-ui.card title="About the slug" icon="shield-check">
                    <p class="text-sm text-ink-muted">The system checks permissions by slug, so it is fixed once the role is saved. Choose it with care: a short, lower-case name such as <code class="rounded bg-surface-muted px-1 text-xs">store_approver</code>.</p>
                </x-ui.card>
            @endif
        </x-slot:aside>
    </x-ui.with-aside>
</div>
