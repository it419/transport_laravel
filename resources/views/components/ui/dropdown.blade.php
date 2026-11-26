@props(['align' => 'right', 'width' => 'w-48', 'label' => 'Actions'])
{{--
    Action menu. The "trigger" slot replaces the default "⋯" button. Items go in the default slot as
    <x-ui.dropdown-item>. Closes on Esc, a click outside, or choosing an item.
--}}
<div x-data="{ open: false }" class="relative inline-block text-left" @keydown.escape.stop="open = false" @click.outside="open = false">
    <div @click="open = ! open">
        @isset($trigger)
            {{ $trigger }}
        @else
            <button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-ink-subtle hover:bg-surface-muted hover:text-ink" :aria-expanded="open" aria-haspopup="menu" aria-label="{{ $label }}">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg>
            </button>
        @endisset
    </div>
    <div x-cloak x-show="open" x-transition.origin.top role="menu" @click="open = false"
         {{ $attributes->merge(['class' => 'absolute z-30 mt-1 '.$width.' overflow-hidden rounded-md border border-line bg-surface p-1 shadow-lg '.($align === 'left' ? 'left-0' : 'right-0')]) }}>
        {{ $slot }}
    </div>
</div>
