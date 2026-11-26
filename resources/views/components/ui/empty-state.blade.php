@props(['icon' => 'inbox', 'title'])
{{-- No data yet. Say what is missing and, in the slot, what to do about it (a sentence or a button). --}}
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-8 text-center']) }}>
    <span class="flex h-9 w-9 items-center justify-center rounded-md border border-line bg-surface-muted text-ink-subtle">
        <x-ui.icon :name="$icon" class="h-4 w-4" />
    </span>
    <p class="mt-3 text-sm font-medium text-ink">{{ $title }}</p>
    @if (trim($slot) !== '')
        <div class="mt-1 max-w-sm text-sm text-ink-subtle">{{ $slot }}</div>
    @endif
</div>
