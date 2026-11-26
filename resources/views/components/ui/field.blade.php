@props(['label', 'for' => null, 'name' => null, 'hint' => null, 'required' => false])
{{--
    Label + control + hint + validation message. The message comes from $errors for "name" (or "for").
    <x-ui.field label="RC number" for="rc" name="rc_number" required><x-ui.input id="rc" name="rc_number" /></x-ui.field>
--}}
@php($key = $name ?? $for)
@php($message = $key ? $errors->first($key) : null)
<div {{ $attributes->merge(['class' => 'space-y-1.5']) }}>
    <label @if ($for) for="{{ $for }}" @endif class="block text-[13px] font-medium text-ink">
        {{ $label }}
        @if ($required)<span class="text-red-600" aria-hidden="true">*</span>@endif
    </label>
    {{ $slot }}
    @if ($message)
        <p class="flex items-center gap-1 text-xs text-red-700 dark:text-red-300" @if ($for) id="{{ $for }}-error" @endif>
            <x-ui.icon name="x-circle" class="h-3.5 w-3.5" />{{ $message }}
        </p>
    @elseif ($hint)
        <p class="text-xs text-ink-subtle">{{ $hint }}</p>
    @endif
</div>
