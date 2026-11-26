@php
    $date = fn ($d) => $d && $d !== '0000-00-00' ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : null;
    $extension = strtoupper(pathinfo((string) $r->format_doc_document, PATHINFO_EXTENSION));
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Formats and Documents' => route('formats.index'), $r->format_name => null]" :title="$r->format_name">
        @if ($canEdit)<x-ui.button variant="secondary" icon="wrench" :href="route('formats.edit', $r->format_id)">Edit</x-ui.button>@endif
        @if ($hasFile && $canOpen)<x-ui.button icon="external-link" :href="route('formats.document', $r->format_id)" target="_blank" rel="noopener">Open document</x-ui.button>@endif
    </x-ui.page-header>

    <x-ui.card title="Format" icon="file-text" class="max-w-2xl" flush>
        <dl class="divide-y divide-line">
            <div class="grid grid-cols-3 gap-4 px-4 py-3 text-sm">
                <dt class="text-ink-subtle">Document</dt>
                <dd class="col-span-2 text-ink">
                    @if (! \App\Services\Formats\FormatDocuments::hasFile($r))
                        <span class="text-ink-subtle">No file uploaded</span>
                    @elseif ($hasFile)
                        <span class="inline-flex items-center gap-2"><x-ui.badge :tone="$extension === 'PDF' ? 'danger' : 'info'">{{ $extension }}</x-ui.badge>{{ $r->format_doc_document }}</span>
                    @else
                        <span class="inline-flex items-center gap-2 text-ink-muted"><x-ui.icon name="alert-triangle" class="h-4 w-4" />{{ $r->format_doc_document }} is not on this server (it may only exist where the old system runs).</span>
                    @endif
                </dd>
            </div>
            <div class="grid grid-cols-3 gap-4 px-4 py-3 text-sm"><dt class="text-ink-subtle">Added</dt><dd class="col-span-2 tabular-nums text-ink">{{ $date($r->added_date) ?? '—' }}</dd></div>
            @if ($date($r->updated_date))
                <div class="grid grid-cols-3 gap-4 px-4 py-3 text-sm"><dt class="text-ink-subtle">Last edited</dt><dd class="col-span-2 tabular-nums text-ink">{{ $date($r->updated_date) }}</dd></div>
            @endif
        </dl>
    </x-ui.card>
</div>
