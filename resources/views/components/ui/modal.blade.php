@props(['name', 'title', 'description' => null, 'width' => 'max-w-lg'])
{{--
    Dialog opened with $dispatch('open-modal', 'name') and closed with $dispatch('close-modal', 'name'), Esc,
    the X or a click on the backdrop. Focus moves into the dialog and is kept there. Named slot "footer" for actions.
    From Livewire: $this->dispatch('open-modal', 'name'). Livewire sends the name as ['name'], Alpine as 'name';
    both (and {name: 'name'}) are accepted.
--}}
<div x-data="{ open: false, is(d) { return (Array.isArray(d) ? d[0] : (d !== null && typeof d === 'object' ? d.name : d)) === @js($name) } }"
     @open-modal.window="if (is($event.detail)) { open = true; $nextTick(() => $refs.panel.querySelector('[autofocus], input, select, textarea, button')?.focus()) }"
     @close-modal.window="if (is($event.detail)) open = false"
     @keydown.escape.window="open = false">
    <div x-cloak x-show="open" class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="modal-{{ $name }}-title">
        <div x-show="open" x-transition.opacity class="absolute inset-0 bg-navy-950/40 dark:bg-black/60" @click="open = false"></div>
        <div x-ref="panel" x-show="open" x-trap.noscroll="open"
             x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="translate-y-2 opacity-0 sm:translate-y-0 sm:scale-[0.98]"
             x-transition:leave="transition duration-100 ease-in" x-transition:leave-end="opacity-0"
             {{ $attributes->merge(['class' => 'relative w-full '.$width.' overflow-hidden rounded-lg border border-line bg-surface shadow-xl']) }}>
            <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                <div>
                    <h2 id="modal-{{ $name }}-title" class="text-base font-semibold text-ink">{{ $title }}</h2>
                    @if ($description)
                        <p class="mt-0.5 text-sm text-ink-subtle">{{ $description }}</p>
                    @endif
                </div>
                <button type="button" class="-mr-1 rounded-md p-1 text-ink-subtle hover:bg-surface-muted hover:text-ink" @click="open = false" aria-label="Close">
                    <x-ui.icon name="x" class="h-4 w-4" />
                </button>
            </div>
            <div class="max-h-[70vh] overflow-y-auto px-5 py-4">{{ $slot }}</div>
            @isset($footer)
                <div class="flex flex-wrap justify-end gap-2 border-t border-line bg-surface-muted px-5 py-3">{{ $footer }}</div>
            @endisset
        </div>
    </div>
</div>
