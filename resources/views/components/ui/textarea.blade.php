@props(['name' => null])
@php($invalid = $name && $errors->has($name))
<textarea @if ($name) name="{{ $name }}" @endif @if ($invalid) aria-invalid="true" @endif {{ $attributes->merge(['rows' => 3, 'class' => 'ui-control py-2']) }}>{{ $slot }}</textarea>
