@props(['tone' => 'info', 'title' => null])
@php
    $tones = [
        'info' => ['info', 'border-primary-200 bg-primary-50 text-primary-900 dark:border-primary-500/30 dark:bg-primary-500/10 dark:text-primary-100', 'status'],
        'success' => ['check-circle', 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-100', 'status'],
        'warning' => ['alert-triangle', 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100', 'alert'],
        'danger' => ['x-circle', 'border-red-200 bg-red-50 text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-100', 'alert'],
    ];
    [$icon, $classes, $role] = $tones[$tone] ?? $tones['info'];
@endphp
<div role="{{ $role }}" {{ $attributes->merge(['class' => 'flex gap-2.5 rounded-md border px-3 py-2.5 text-sm '.$classes]) }}>
    <x-ui.icon :name="$icon" class="mt-px h-4 w-4" />
    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        {{ $slot }}
    </div>
</div>
