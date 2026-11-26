@props(['name' => null, 'options' => [], 'placeholder' => null])
{{-- Native select (keyboard and mobile friendly). Pass options as [value => label] or put <option>s in the slot. --}}
@php
    $invalid = $name && $errors->has($name);
    $selected = (string) ($name ? old($name, $attributes->get('value')) : $attributes->get('value'));
@endphp
<select @if ($name) name="{{ $name }}" @endif @if ($invalid) aria-invalid="true" @endif {{ $attributes->merge(['class' => 'ui-control h-9 pr-8']) }}>
    @if ($placeholder)
        <option value="">{{ $placeholder }}</option>
    @endif
    @foreach ($options as $value => $label)
        <option value="{{ $value }}" @selected($selected === (string) $value)>{{ $label }}</option>
    @endforeach
    {{ $slot }}
</select>
