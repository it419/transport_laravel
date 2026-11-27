@props([
    'search',
    'choose',
    'results' => [],
    'chosen' => null,
    'name' => null,
    'placeholder' => 'Type to search',
    'empty' => 'Nothing matches. Try fewer letters.',
])
{{--
    Type-to-search picker for lists too long for a select (thousands of stoppages). The Livewire component searches on
    the server: $search names its text property, $results is one page of matches ([id, name, hint]) and $choose names
    the method that takes the chosen id and checks it. The chosen value shows in the box until the person types.
    Keyboard: ↓ ↑ move, Enter chooses, Esc closes.
--}}
@php
    $id = $attributes->get('id') ?? 'search-select-'.\Illuminate\Support\Str::random(6);
    $list = $id.'-list';
    $invalid = $name && $errors->has($name);
@endphp
<div class="relative"
     x-data="{
        open: false,
        active: 0,
        options() { return [...this.$refs.list.querySelectorAll('[role=option]')] },
        move(step) {
            const options = this.options()
            this.open = true
            if (! options.length) return
            this.active = (this.active + step + options.length) % options.length
            options[this.active].scrollIntoView({ block: 'nearest' })
        },
        pick() { this.options()[this.active]?.click() },
     }"
     @click.outside="open = false"
     @keydown.escape.stop="open = false">
    <div class="relative">
        <x-ui.icon name="search" class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-subtle" />
        <input type="text" id="{{ $id }}" x-ref="input" autocomplete="off" spellcheck="false"
               role="combobox" aria-autocomplete="list" aria-controls="{{ $list }}" :aria-expanded="open"
               :aria-activedescendant="open ? '{{ $list }}-' + active : null"
               @if ($invalid) aria-invalid="true" @endif
               wire:model.live.debounce.250ms="{{ $search }}"
               placeholder="{{ $chosen ?? $placeholder }}"
               @focus="open = true" @input="open = true; active = 0"
               @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
               @keydown.enter.prevent="open && pick()" @keydown.tab="open = false"
               {{ $attributes->except('id')->class(['ui-control h-9 pl-8', 'placeholder:text-ink' => $chosen !== null]) }}>
    </div>
    <ul x-cloak x-show="open" x-ref="list" id="{{ $list }}" role="listbox"
        class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-line bg-surface p-1 shadow-lg">
        @forelse ($results as $i => $result)
            <li id="{{ $list }}-{{ $i }}" role="option" wire:key="{{ $list }}-{{ $result['id'] }}"
                :aria-selected="active === {{ $i }}"
                :class="active === {{ $i }} ? 'bg-surface-muted text-ink' : 'text-ink-muted'"
                @mouseenter="active = {{ $i }}"
                @click="open = false"
                wire:click="{{ $choose }}({{ (int) $result['id'] }})"
                class="flex cursor-pointer items-baseline justify-between gap-3 rounded px-2.5 py-1.5 text-sm">
                <span class="min-w-0 truncate">{{ $result['name'] }}</span>
                @if (($result['hint'] ?? '') !== '')
                    <span class="shrink-0 text-xs text-ink-subtle">{{ $result['hint'] }}</span>
                @endif
            </li>
        @empty
            <li class="px-2.5 py-1.5 text-sm text-ink-subtle">{{ $empty }}</li>
        @endforelse
    </ul>
</div>
