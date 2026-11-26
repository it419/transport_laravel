@props(['paginator'])
{{-- "1–25 of 1,906" plus previous/next and a few page numbers. Works with LengthAwarePaginator (and Livewire's WithPagination). --}}
@php
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();
    $pages = collect([1, $current - 1, $current, $current + 1, $last])->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values();
@endphp
<span class="tabular-nums">
    @if ($paginator->total() > 0)
        {{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }}
    @else
        No results
    @endif
</span>
@if ($last > 1)
    <nav class="flex items-center gap-1" aria-label="Pagination">
        <a href="{{ $paginator->previousPageUrl() ?? '#' }}" @class(['inline-flex h-7 w-7 items-center justify-center rounded-md border border-line', 'pointer-events-none opacity-40' => $paginator->onFirstPage(), 'hover:bg-surface-muted' => ! $paginator->onFirstPage()]) aria-label="Previous page">
            <x-ui.icon name="chevron-right" class="h-3.5 w-3.5 rotate-180" />
        </a>
        @foreach ($pages as $i => $page)
            @if ($i > 0 && $page - $pages[$i - 1] > 1)
                <span class="px-1">…</span>
            @endif
            <a href="{{ $paginator->url($page) }}" @class([
                'inline-flex h-7 min-w-7 items-center justify-center rounded-md px-2 tabular-nums',
                'bg-navy-900 font-semibold text-white dark:bg-gold-400 dark:text-navy-950' => $page === $current,
                'border border-line hover:bg-surface-muted' => $page !== $current,
            ]) @if ($page === $current) aria-current="page" @endif>{{ $page }}</a>
        @endforeach
        <a href="{{ $paginator->nextPageUrl() ?? '#' }}" @class(['inline-flex h-7 w-7 items-center justify-center rounded-md border border-line', 'pointer-events-none opacity-40' => ! $paginator->hasMorePages(), 'hover:bg-surface-muted' => $paginator->hasMorePages()]) aria-label="Next page">
            <x-ui.icon name="chevron-right" class="h-3.5 w-3.5" />
        </a>
    </nav>
@endif
