@props(['sortable' => false, 'direction' => null, 'num' => false])
{{--
    Table header cell. sortable + direction ('asc' | 'desc' | null) shows the sort indicator and sets aria-sort;
    wire the click yourself, e.g. <x-ui.th sortable :direction="$sort === 'name' ? $dir : null" wire:click="sortBy('name')">.
--}}
<th scope="col" @if ($sortable) aria-sort="{{ $direction === 'asc' ? 'ascending' : ($direction === 'desc' ? 'descending' : 'none') }}" @endif
    @class(['num' => $num])>
    @if ($sortable)
        <button type="button" {{ $attributes->merge(['class' => 'group inline-flex items-center gap-1 rounded hover:text-ink '.($direction ? 'text-ink' : '')]) }}>
            {{ $slot }}
            <span class="flex flex-col text-[8px] leading-[7px]" aria-hidden="true">
                <span @class(['text-ink' => $direction === 'asc', 'opacity-40 group-hover:opacity-70' => $direction !== 'asc'])>▲</span>
                <span @class(['text-ink' => $direction === 'desc', 'opacity-40 group-hover:opacity-70' => $direction !== 'desc'])>▼</span>
            </span>
        </button>
    @else
        {{ $slot }}
    @endif
</th>
