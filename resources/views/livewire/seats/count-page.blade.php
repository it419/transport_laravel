@php($area = \App\Livewire\Seats\SeatAccess::area($kind))
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="[$area => null, 'Seat Control' => route('managements.show', (string) $k['group']), ucfirst($k['what']).' counts' => null]"
                      :title="ucfirst($k['what']).' counts'"
                      :description="'Each of your academies: how many '.$k['what'].' it has now against its limit. '.($kind === 'vehicle' ? 'Counted: active, approved trust and contract vehicles (private ones are left out) and their seats.' : 'Counted: active, approved '.$k['what'].'.')" />

    <div class="grid gap-4 sm:grid-cols-3">
        <x-ui.card><p class="text-sm text-ink-subtle">Academies</p><p class="text-3xl font-semibold tabular-nums text-ink">{{ count($academies) }}</p></x-ui.card>
        <x-ui.card><p class="text-sm text-ink-subtle">With a limit</p><p class="text-3xl font-semibold tabular-nums text-ink">{{ $withLimit }}</p></x-ui.card>
        <x-ui.card><p class="text-sm text-ink-subtle">Over the limit</p><p @class(['text-3xl font-semibold tabular-nums', 'text-red-700 dark:text-red-300' => $over > 0, 'text-ink' => $over === 0])>{{ $over }}</p></x-ui.card>
    </div>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-64" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Academy</th>
                <th scope="col">Zone</th>
                <th scope="col" class="text-right">{{ ucfirst($k['what']) }} now / limit</th>
                @if ($kind === 'vehicle')<th scope="col" class="text-right">Seats now / limit</th>@endif
                <th scope="col">State</th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $r)
                <tr wire:key="count-{{ $r['academy_id'] }}">
                    <td class="font-medium">{{ $r['academy'] }}</td>
                    <td class="text-ink-muted">{{ $r['zone'] }}</td>
                    <td class="text-right tabular-nums">{{ number_format($r['count']) }} <span class="text-ink-subtle">/ {{ $r['limit'] === null ? '—' : number_format($r['limit']) }}</span></td>
                    @if ($kind === 'vehicle')<td class="text-right tabular-nums">{{ number_format($r['seats']) }} <span class="text-ink-subtle">/ {{ $r['seatLimit'] === null ? '—' : number_format($r['seatLimit']) }}</span></td>@endif
                    <td>
                        @if ($r['over'])
                            <x-ui.badge tone="danger" dot>Over the limit</x-ui.badge>
                        @elseif ($r['limit'] === null)
                            <x-ui.badge tone="neutral" dot>No limit set</x-ui.badge>
                        @else
                            <x-ui.badge tone="success" dot>Within</x-ui.badge>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $kind === 'vehicle' ? 5 : 4 }}"><x-ui.empty-state icon="chart" title="No academies">You have no active academy.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</div>
