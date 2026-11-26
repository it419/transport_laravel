@props(['id', 'model', 'accept' => '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx', 'hint' => null, 'current' => null])
{{--
    File picker as a drop zone: drag a file onto it or click to browse. The real <input type="file"> keeps its id and
    wire:model, so Livewire uploads exactly as with a plain input. Shows the chosen file's name and size.
    <x-ui.file-drop id="document" model="document" hint="PDF, up to 10 MB." :current="$currentFile" />
--}}
<div x-data="{ over: false, name: null, size: null,
        pick(file) { this.name = file ? file.name : null; this.size = file ? (file.size >= 1048576 ? (file.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(file.size / 1024)) + ' KB') : null } }"
     {{ $attributes->merge(['class' => 'space-y-2']) }}>
    @if ($current)
        <p class="flex items-center gap-2 text-sm text-ink-muted"><x-ui.icon name="file-text" class="h-4 w-4" />Current file: <span class="font-medium text-ink">{{ $current }}</span></p>
    @endif
    <label for="{{ $id }}"
           @dragover.prevent="over = true" @dragleave.prevent="over = false"
           @drop.prevent="over = false; if ($event.dataTransfer.files.length) { $refs.input.files = $event.dataTransfer.files; $refs.input.dispatchEvent(new Event('change', { bubbles: true })) }"
           :class="over ? 'border-primary-500 bg-primary-50 dark:bg-primary-500/10' : 'border-line hover:border-line-strong hover:bg-surface-muted'"
           class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed px-6 py-7 text-center transition-colors">
        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-surface-muted text-ink-subtle ring-1 ring-line"><x-ui.icon name="upload" class="h-5 w-5" /></span>
        <span class="text-sm text-ink" x-show="! name">Drop a file here or <span class="font-medium text-primary-700 underline-offset-2 hover:underline dark:text-primary-300">browse</span></span>
        <span class="text-sm font-medium text-ink" x-show="name" x-cloak><span x-text="name"></span> <span class="font-normal text-ink-subtle" x-text="'· ' + size"></span></span>
        @if ($hint)<span class="text-xs text-ink-subtle">{{ $hint }}</span>@endif
        <span wire:loading wire:target="{{ $model }}" class="text-xs text-ink-subtle">Uploading…</span>
    </label>
    <input id="{{ $id }}" x-ref="input" type="file" wire:model="{{ $model }}" accept="{{ $accept }}" class="sr-only"
           @change="pick($event.target.files[0])">
</div>
