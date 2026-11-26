@props(['module', 'label', 'pinned' => false])
{{-- Star / unstar a management (Home's Favourites, HomePage::togglePin). A button next to the block's link, never inside it. --}}
<button type="button" wire:click="togglePin(@js((string) $module))" wire:loading.attr="disabled" wire:target="togglePin"
        aria-pressed="{{ $pinned ? 'true' : 'false' }}" aria-label="{{ $pinned ? 'Remove '.$label.' from favourites' : 'Add '.$label.' to favourites' }}" title="{{ $pinned ? 'Remove from favourites' : 'Add to favourites' }}"
        {{ $attributes->merge(['class' => 'inline-flex h-7 w-7 items-center justify-center rounded-md transition hover:bg-surface-muted '.($pinned ? 'text-gold-500 dark:text-gold-400' : 'text-ink-subtle hover:text-gold-600')]) }}>
    <x-ui.icon name="star" class="h-4 w-4 {{ $pinned ? 'fill-current' : '' }}" />
</button>
