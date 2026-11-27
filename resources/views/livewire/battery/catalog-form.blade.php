<div class="space-y-5">
    <x-ui.page-header banner icon="zap"
                      :breadcrumbs="['Fleet' => null, 'Battery Management' => route('managements.show', '4'), $meta['plural'] => \App\Livewire\Battery\Kinds::route($kind, 'index'), ($itemId ? 'Rename' : 'Add') => null]"
                      :title="($itemId ? 'Rename ' : 'Add ').strtolower($meta['label'])"
                      :description="'A '.strtolower($meta['label']).' is offered when a battery is added or changed. Each name is kept once.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <x-ui.field label="Name" for="name" name="name" required>
                    <x-ui.input id="name" name="name" wire:model.live.debounce.300ms="name" maxlength="100" autocomplete="off" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="\App\Livewire\Battery\Kinds::route($kind, 'index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $itemId ? 'Save' : 'Add '.strtolower($meta['label']) }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card :title="'Similar '.strtolower($meta['plural'])" icon="search">
                @if ($similar->isEmpty())
                    <p class="text-sm text-ink-muted">{{ mb_strlen(trim($name)) < 2 ? 'Type a name to see the ones that look like it.' : 'None look like this name.' }}</p>
                @else
                    <ul class="space-y-1 text-sm">
                        @foreach ($similar as $s)
                            <li class="flex justify-between gap-2"><span class="text-ink">{{ $s->name }}</span>@if ((int) $s->status !== 1)<span class="text-xs text-ink-subtle">inactive</span>@endif</li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
