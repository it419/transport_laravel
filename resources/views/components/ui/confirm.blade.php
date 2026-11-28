@props(['name', 'title', 'confirm' => 'Delete', 'cancel' => 'Cancel', 'tone' => 'danger'])
{{--
    Confirmation for destructive or irreversible actions. Open with $dispatch('open-modal', 'name').
    Put the consequence in the slot ("This removes the vehicle from all routes."). Wire the confirm button
    through attributes, e.g. <x-ui.confirm name="delete-vehicle" title="Delete vehicle?" wire:click="delete">.
--}}
<x-ui.modal :name="$name" :title="$title" width="max-w-md">
    <div class="flex gap-3">
        <span @class([
            'flex h-9 w-9 shrink-0 items-center justify-center rounded-full',
            'bg-red-50 text-red-600 dark:bg-red-500/15 dark:text-red-300' => $tone === 'danger',
            'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' => $tone !== 'danger',
        ])>
            <x-ui.icon name="alert-triangle" class="h-4 w-4" />
        </span>
        <div class="text-sm text-ink-muted">{{ $slot }}</div>
    </div>
    <x-slot:footer>
        {{-- Inside the modal: closing is its own `open` (no name to pass, nothing for the CSP-safe Alpine to refuse) --}}
        <x-ui.button variant="secondary" x-on:click="open = false">{{ $cancel }}</x-ui.button>
        <x-ui.button :variant="$tone === 'danger' ? 'danger' : 'primary'" {{ $attributes }} x-on:click="open = false">{{ $confirm }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
