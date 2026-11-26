@props(['tone' => 'neutral', 'icon' => null, 'dot' => false])
{{-- Small status labels. Status colours (success / warning / danger) always carry a text label; add a dot or icon where space allows. --}}
@php
    $tones = [
        'neutral' => ['bg-surface-muted text-ink-muted ring-line', 'bg-ink-subtle'],
        'primary' => ['bg-primary-50 text-primary-700 ring-primary-200 dark:bg-primary-500/15 dark:text-primary-200 dark:ring-primary-500/30', 'bg-primary-500'],
        'accent' => ['bg-gold-50 text-gold-800 ring-gold-200 dark:bg-gold-400/15 dark:text-gold-200 dark:ring-gold-400/30', 'bg-gold-500'],
        'success' => ['bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30', 'bg-emerald-500'],
        'warning' => ['bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-500/15 dark:text-amber-200 dark:ring-amber-500/30', 'bg-amber-500'],
        'danger' => ['bg-red-50 text-red-700 ring-red-200 dark:bg-red-500/15 dark:text-red-300 dark:ring-red-500/30', 'bg-red-500'],
    ];
    [$classes, $dotClass] = $tones[$tone] ?? $tones['neutral'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset '.$classes]) }}>
    @if ($dot)
        <span class="h-1.5 w-1.5 rounded-full {{ $dotClass }}" aria-hidden="true"></span>
    @elseif ($icon)
        <x-ui.icon :name="$icon" class="h-3.5 w-3.5" />
    @endif
    {{ $slot }}
</span>
