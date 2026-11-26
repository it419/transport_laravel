{{--
    Main content with a side column on wide screens (≥ 1280 px): the side column sticks while the main one scrolls,
    and moves under the main content on smaller screens. Put supporting, real information in the "aside" slot.
--}}
<div {{ $attributes->merge(['class' => 'grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem] 2xl:grid-cols-[minmax(0,1fr)_26rem]']) }}>
    <div class="min-w-0">{{ $slot }}</div>
    <aside class="space-y-5 xl:sticky xl:top-6">{{ $aside }}</aside>
</div>
