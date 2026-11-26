<div class="space-y-5">
    <x-ui.page-header banner icon="building" :breadcrumbs="['Office' => null, 'Software Management' => route('managements.show', '46'), 'Banks' => route('software.banks.index'), ($id ? 'Edit' : 'Add') => null]"
                      :title="$id ? 'Edit bank' : 'Add bank'" description="The name is what people pick from; the alias is the short form kept with it." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Bank name" for="name" name="name" required hint="The same name is refused in any mix of capitals.">
                        <x-ui.input id="name" name="name" wire:model.live.debounce.300ms="name" maxlength="255" autocomplete="off" />
                    </x-ui.field>
                    <x-ui.field label="Alias name" for="alias" name="alias" required hint="For example sbi or bank_of_baroda.">
                        <x-ui.input id="alias" name="alias" wire:model="alias" maxlength="255" autocomplete="off" />
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('software.banks.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $id ? 'Save changes' : 'Save bank' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Already in the list" icon="search">
                <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ number_format($total) }}</span> banks in the list</p>
                @if (trim($name) === '')
                    <p class="mt-3 text-sm text-ink-subtle">Start typing a name to see the banks that look like it, so the same bank is not added twice.</p>
                @elseif ($similar->isEmpty())
                    <p class="mt-3 flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-300"><x-ui.icon name="check-circle" class="h-4 w-4" />Nothing like it yet.</p>
                @else
                    <ul class="mt-3 divide-y divide-line rounded-lg border border-line">
                        @foreach ($similar as $bank)
                            <li class="px-3 py-2 text-sm text-ink">{{ $bank }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
