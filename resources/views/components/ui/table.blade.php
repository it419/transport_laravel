@props(['sticky' => false, 'maxHeight' => 'max-h-[32rem]'])
{{--
    Data table frame. Put <thead>/<tbody> in the slot and use <x-ui.th> for sortable headers.
    Named slots: "toolbar" (search, filters, bulk actions) above, "footer" (pagination) below.
    Columns that hold numbers get class="num". Wide tables scroll sideways inside the frame.
--}}
<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-lg border border-line bg-surface shadow-card']) }}>
    @isset($toolbar)
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-3 py-2.5">{{ $toolbar }}</div>
    @endisset
    <div @class(['scrollbar-thin overflow-x-auto', 'overflow-y-auto '.$maxHeight => $sticky])>
        <table class="ui-table">
            {{ $slot }}
        </table>
    </div>
    @isset($footer)
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-3 py-2.5 text-xs text-ink-subtle">{{ $footer }}</div>
    @endisset
</div>
