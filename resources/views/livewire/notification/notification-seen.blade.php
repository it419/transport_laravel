@php
    use App\Support\Name;
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Notification Management' => route('managements.show', '18'), 'Notifications' => route('notification.index'), 'Who has seen it' => null]"
                      title="Who has seen it"
                      :description="'Notice to '.($row->role_name ?: 'a removed role').', added '.($row->added_date > '1000-01-01' ? Carbon::parse($row->added_date)->format('d M Y') : '—').'. Seen means the staff member pressed OK on it on their dashboard.'" />

    <x-ui.with-aside>
        <div class="grid gap-5 lg:grid-cols-2">
            <x-ui.card :title="'Seen ('.$seen->count().')'" icon="check-circle" flush>
                @forelse ($seen as $s)
                    <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-2.5 last:border-b-0">
                        <span class="text-sm font-medium text-ink">{{ Name::display($s->name) ?: '—' }}</span>
                        <span class="whitespace-nowrap text-xs tabular-nums text-ink-subtle">{{ Carbon::parse($s->seen_at)->format('d-m-Y H:i') }}</span>
                    </div>
                @empty
                    <x-ui.empty-state icon="eye" title="Nobody has seen it yet" />
                @endforelse
            </x-ui.card>
            <x-ui.card :title="'Not seen yet ('.$notSeen->count().')'" icon="eye-off" flush>
                @forelse ($notSeen as $s)
                    <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-2.5 last:border-b-0">
                        <span class="text-sm font-medium text-ink">{{ Name::display($s->name) ?: '—' }}</span>
                        <span class="whitespace-nowrap text-xs tabular-nums text-ink-subtle">{{ $s->mobile_number ?: 'no mobile' }}</span>
                    </div>
                @empty
                    <x-ui.empty-state icon="check-circle" title="Everyone in the role has seen it" />
                @endforelse
            </x-ui.card>
        </div>
        <x-slot:aside>
            <x-ui.card title="Seen so far" icon="chart" info="Out of the active, approved staff who have this role today. Someone who has seen it and since moved to another role is listed under Seen but not counted here.">
                <p class="text-3xl font-semibold tabular-nums text-ink">{{ $seenOfAudience }} <span class="text-base font-normal text-ink-muted">of {{ $audience }}</span></p>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-surface-muted ring-1 ring-line" aria-hidden="true">
                    <div class="h-full rounded-full bg-emerald-500" style="width: {{ $audience > 0 ? min(100, round($seenOfAudience / $audience * 100)) : 0 }}%"></div>
                </div>
            </x-ui.card>
            <x-ui.card title="The notice" icon="bell">
                <p class="whitespace-pre-line text-sm text-ink">{{ $row->description }}</p>
                @if (trim((string) $row->notification_document) !== '')
                    <a href="{{ route('notification.document', $row->notification_id) }}" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-primary-700 hover:underline dark:text-primary-300"><x-ui.icon name="file-text" class="h-4 w-4" />Document</a>
                @endif
                @if ((int) $row->status !== 1)
                    <p class="mt-2"><x-ui.badge tone="neutral" dot>Switched off: staff no longer see it</x-ui.badge></p>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
