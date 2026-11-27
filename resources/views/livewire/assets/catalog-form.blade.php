@php
    $label = strtolower($meta['label']);
    $plural = strtolower($meta['plural']);
@endphp
<div class="space-y-5">
    <x-ui.page-header banner icon="package" :breadcrumbs="['Office' => null, 'Asset Management' => route('managements.show', '9'), $meta['plural'] => \App\Livewire\Assets\Kinds::route($kind, 'index'), ($id ? 'Edit' : 'Add') => null]"
                      :title="($id ? 'Edit ' : 'Add ').$label"
                      :description="$kind === 'asset' ? 'An asset is stocked per academy under its type, counted in its unit.' : ucfirst($plural).' describe assets.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                @if ($kind === 'asset')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field label="Asset type" for="typeId" name="typeId" required>
                            <x-ui.select id="typeId" name="typeId" wire:model="typeId" placeholder="Select asset type" :options="$types" />
                        </x-ui.field>
                        <x-ui.field label="Unit" for="unitId" name="unitId" required>
                            <x-ui.select id="unitId" name="unitId" wire:model="unitId" placeholder="Select unit" :options="$units" />
                        </x-ui.field>
                    </div>
                @endif
                <x-ui.field :label="$meta['label'].' name'" for="name" name="name" required
                            :hint="$kind === 'asset' ? 'The same name within the same type is refused; similar names are listed on the right.' : 'The same name is refused in any mix of capitals; similar names are listed on the right.'">
                    <x-ui.input id="name" name="name" wire:model.live.debounce.300ms="name" maxlength="{{ $kind === 'type' ? 100 : 255 }}" autocomplete="off" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="\App\Livewire\Assets\Kinds::route($kind, 'index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $id ? 'Save changes' : 'Add '.$label }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Already in the list" icon="search">
                <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ number_format($similar['total']) }}</span> {{ $plural }} in the list</p>
                @if (trim($name) === '')
                    <p class="mt-3 text-sm text-ink-subtle">Start typing a name to see the ones that look like it, so the same thing is not added twice under a slightly different name.</p>
                @elseif ($similar['matchCount'] === 0)
                    <p class="mt-3 flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-300"><x-ui.icon name="check-circle" class="h-4 w-4" />Nothing like it yet.</p>
                @else
                    <p class="mt-3 text-xs font-medium uppercase tracking-wide text-ink-subtle">{{ $similar['matchCount'] }} already named like “{{ trim($name) }}”</p>
                    <ul class="mt-2 divide-y divide-line rounded-lg border border-line">
                        @foreach ($similar['matches'] as $match)
                            <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                <span class="min-w-0 truncate text-ink">{{ $match->name }}</span>
                                @if ((int) $match->status === 1)
                                    <x-ui.badge tone="success" dot>Active</x-ui.badge>
                                @else
                                    <x-ui.badge tone="neutral" dot>Inactive</x-ui.badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($similar['matchCount'] > count($similar['matches']))
                        <p class="mt-2 text-xs text-ink-subtle">and {{ $similar['matchCount'] - count($similar['matches']) }} more.</p>
                    @endif
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
