{{-- The recorded changes of one legacy row (App\Support\RecordChanges::forRecord): $changes --}}
@if ($changes !== [])
    <x-ui.card title="Changes" icon="clipboard">
        <ul class="divide-y divide-line text-sm">
            @foreach ($changes as $ch)
                <li wire:key="change-{{ $ch->id }}" class="grid gap-1 py-2 sm:grid-cols-[11rem_1fr]">
                    <span class="text-ink-subtle">{{ ucfirst(str_replace('_', ' ', $ch->field)) }}</span>
                    <span class="min-w-0">
                        <span class="break-words text-ink">{{ \Illuminate\Support\Str::limit((string) $ch->old_value, 60) ?: '—' }} → {{ \Illuminate\Support\Str::limit((string) $ch->new_value, 60) ?: '—' }}</span>
                        <span class="block text-xs text-ink-subtle">{{ ['edit' => 'Edited', 'fetch' => 'Licence fetch', 'fix' => 'Record fix'][$ch->action] ?? ucfirst($ch->action) }} by {{ $ch->by_name ?: 'staff '.$ch->created_by }}, {{ \Illuminate\Support\Carbon::parse($ch->created_at)->format('d-m-Y H:i') }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </x-ui.card>
@endif
