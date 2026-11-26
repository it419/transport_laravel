@props(['name' => null, 'icon' => null])
{{-- Text-like input (text, number, date, search…). Marks itself invalid when $errors has "name". Dates use the native picker. --}}
@php($invalid = $name && $errors->has($name))
@if ($icon)
    <div class="relative">
        <x-ui.icon :name="$icon" class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-subtle" />
        <input @if ($name) name="{{ $name }}" @endif @if ($invalid) aria-invalid="true" @endif {{ $attributes->merge(['type' => 'text', 'class' => 'ui-control h-9 pl-8']) }}>
    </div>
@else
    <input @if ($name) name="{{ $name }}" @endif @if ($invalid) aria-invalid="true" @endif {{ $attributes->merge(['type' => 'text', 'class' => 'ui-control h-9']) }}>
@endif
