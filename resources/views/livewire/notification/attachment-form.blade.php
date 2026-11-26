@php
    use App\Livewire\Notification\AttachmentForm;
    use App\Services\Notification\AttachmentSends;
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header banner icon="message" :breadcrumbs="['Office' => null, 'Notification Management' => route('managements.show', '18'), 'WhatsApp image or video' => null]"
                      title="WhatsApp image or video"
                      description="An image or a video, with a caption, to every mobile number in a CSV file. Preview shows how many numbers will get it first." />

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card>
                <form wire:submit="preview" class="grid gap-6">
                    <x-ui.field label="Send" for="type" name="type" required>
                        <x-ui.select id="type" name="type" wire:model.live="type" :options="AttachmentForm::TYPES" />
                    </x-ui.field>
                    <div class="grid gap-5 lg:grid-cols-2">
                        <x-ui.field :label="$type === 'video' ? 'Video' : 'Image'" for="media" name="media" required>
                            <x-ui.file-drop id="media" model="media" :accept="$type === 'video' ? '.mp4,.3gp,.mov' : '.jpg,.jpeg,.png,.gif,.webp,.bmp'"
                                            :hint="($type === 'video' ? 'MP4, 3GP or MOV' : 'JPG, PNG, GIF, WEBP or BMP').', up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                        </x-ui.field>
                        <x-ui.field label="Mobile numbers (CSV)" for="csv" name="csv" required>
                            <x-ui.file-drop id="csv" model="csv" accept=".csv,.txt" :hint="'One number per line in the first column, up to '.AttachmentSends::MAX_NUMBERS.' numbers. A header line is fine.'" />
                        </x-ui.field>
                    </div>
                    <x-ui.field label="Caption" for="caption" name="caption" hint="Optional. Plain text; emoji cannot be saved in the old system's log.">
                        <x-ui.textarea id="caption" name="caption" wire:model.live.debounce.400ms="caption" rows="4" maxlength="1000" />
                    </x-ui.field>
                    <div class="flex justify-end gap-2 border-t border-line pt-4">
                        <x-ui.button type="submit" variant="secondary" icon="eye" wire:loading.attr="disabled" wire:target="preview,media,csv">Preview</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($preview !== null)
                @php($count = count($preview['numbers']))
                <x-ui.card :title="'This goes to '.$count.' '.($count === 1 ? 'number' : 'numbers')" icon="users">
                    <p class="text-sm text-ink-muted">Each number gets the {{ $type }} separately, one after another, while this page waits. Numbers are sent as in the old system: 91 is added to 10-digit numbers.</p>
                    @if ($preview['truncated'])
                        <x-ui.alert tone="warning" class="mt-3">The file has more than {{ number_format(\App\Services\Notification\NumberLists::MAX_LINES) }} lines; only the first {{ number_format(\App\Services\Notification\NumberLists::MAX_LINES) }} were read.</x-ui.alert>
                    @endif
                    @if ($preview['bad'] !== [])
                        <div class="mt-3 border-t border-line pt-3">
                            <p class="text-sm font-medium text-ink">Lines left out ({{ $preview['skipped'] }}): not a number</p>
                            <p class="mt-1 text-sm text-ink-muted">{{ implode(', ', $preview['bad']) }}{{ $preview['skipped'] > count($preview['bad']) ? ', …' : '' }}</p>
                        </div>
                    @endif
                    <x-slot:footer>
                        <div class="flex items-center justify-end gap-3">
                            <span wire:loading wire:target="send" class="text-xs">Sending… keep this page open.</span>
                            <x-ui.button icon="message" wire:click="send" wire:loading.attr="disabled" wire:target="send">Send to {{ $count }} {{ $count === 1 ? 'number' : 'numbers' }}</x-ui.button>
                        </div>
                    </x-slot:footer>
                </x-ui.card>
            @endif
        </div>
        <x-slot:aside>
            <x-ui.card title="Recently sent" icon="message" flush>
                @forelse ($recent as $r)
                    <div class="border-b border-line px-4 py-3 last:border-b-0">
                        <p class="text-sm text-ink"><span class="font-medium capitalize">{{ $r->attachment_type }}</span> · {{ (int) $r->sent_count }} of {{ (int) $r->total_numbers }} sent{{ (int) $r->failed_count ? ', '.(int) $r->failed_count.' failed' : '' }}</p>
                        @if (trim((string) $r->caption) !== '')
                            <p class="mt-0.5 line-clamp-2 text-sm text-ink-muted">{{ $r->caption }}</p>
                        @endif
                        <p class="mt-1 text-xs text-ink-subtle">{{ $r->added_date ? Carbon::parse($r->added_date)->format('d M Y, H:i') : '—' }}</p>
                    </div>
                @empty
                    <p class="px-4 py-3 text-sm text-ink-muted">Nothing sent from this page yet.</p>
                @endforelse
            </x-ui.card>
            <x-ui.card title="Longer lists" icon="info">
                <p class="text-sm text-ink-muted">For more than {{ AttachmentSends::MAX_NUMBERS }} numbers, or a document, use <a href="{{ route('notification.bulk.create') }}" class="font-medium text-primary-700 hover:underline dark:text-primary-300">Bulk message</a>: it sends in the background, even when the page is closed.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
