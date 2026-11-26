@php
    $fmt = fn (?string $d) => ($c = \App\Queries\Documents\DocumentQuery::date(substr((string) $d, 0, 10))) ? $c->format('d-m-Y') : '—';
    $paperList = fn (array $list) => implode(', ', array_map(fn ($p) => $papers[$p]['label'], $list));
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Document Management' => route('documents.index'), 'Papers issued out' => null]" title="Papers issued out"
                      description="Vehicle papers handed to someone (for the RTO, a renewal, an inspection), until they come back. A paper is out while its status is “Issued”; every issue is kept in the history." />

    <div class="grid gap-4 sm:grid-cols-3">
        <x-ui.card>
            <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums text-ink">{{ $vehiclesOut }}</span> {{ $vehiclesOut === 1 ? 'vehicle has' : 'vehicles have' }} papers out</p>
            <p class="mt-1 text-xs text-ink-subtle">With the filters above.</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-sm text-ink-muted"><span @class(['text-2xl font-semibold tabular-nums', 'text-red-700 dark:text-red-300' => $longOut > 0, 'text-ink' => $longOut === 0])>{{ $longOut }}</span> out for over 30 days</p>
            <p class="mt-1 text-xs text-ink-subtle">Counted from the issue date; papers with no recorded date are not counted.</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums text-ink">{{ $returnedThisMonth }}</span> returned this month</p>
            <p class="mt-1 text-xs text-ink-subtle">Since {{ now()->startOfMonth()->format('d-m-Y') }}.</p>
        </x-ui.card>
    </div>

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.table>
                <x-slot:toolbar>
                    <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Search RC number…" wire:model.live.debounce.300ms="search" aria-label="Search RC number" /></div>
                    <x-ui.select class="w-full sm:w-52" wire:model.live="categoryId" placeholder="All categories" :options="$categories" aria-label="Category" />
                    <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
                </x-slot:toolbar>
                <thead>
                    <tr>
                        <th scope="col">Vehicle</th>
                        <th scope="col">Papers out</th>
                        <th scope="col">With</th>
                        <th scope="col">Since</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($out as $entry)
                        @php($from = $since($entry))
                        @php($d = $days($from))
                        <tr wire:key="out-{{ $entry->key }}">
                            <td><span class="font-medium tabular-nums">{{ $entry->rc_number }}</span><p class="text-xs text-ink-subtle">{{ $entry->category_name ?? '—' }}</p></td>
                            <td class="text-sm">{{ $paperList($entry->papers) }}</td>
                            <td class="text-sm">
                                @if ($entry->issue)
                                    {{ $entry->issue->issued_to ?? 'Not recorded' }}
                                    <p class="text-xs tabular-nums text-ink-subtle">{{ $entry->issue->issued_mobile ?? '' }}{{ $entry->issue->purpose ? ' · '.$entry->issue->purpose : '' }}</p>
                                @else
                                    {{ trim((string) ($entry->row->issued_name ?? '')) ?: 'Not recorded' }}
                                    <p class="text-xs text-ink-subtle">No issue on record here (old system or the documents page)</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-sm tabular-nums">
                                {{ $fmt($from) }}
                                @if ($d !== null)<p @class(['text-xs', 'text-red-700 dark:text-red-300' => $d > 30, 'text-ink-subtle' => $d <= 30])>{{ $d }} {{ $d === 1 ? 'day' : 'days' }}</p>@endif
                            </td>
                            <td class="w-px whitespace-nowrap text-right">
                                @if ($entry->issue?->file)
                                    <a href="{{ route('documents.file', ['issue' => $entry->issue->id]) }}" target="_blank" rel="noopener" class="mr-2 text-xs text-primary-700 hover:underline dark:text-primary-300">Receipt</a>
                                @elseif (! $entry->issue && trim((string) ($entry->row->issued_file ?? '')) !== '')
                                    <a href="{{ route('documents.row-file', ['row' => $entry->row->id]) }}" target="_blank" rel="noopener" class="mr-2 text-xs text-primary-700 hover:underline dark:text-primary-300">Receipt</a>
                                @endif
                                <x-ui.button size="sm" variant="secondary" data-testid="return-{{ $entry->key }}" wire:click="confirmReturn('{{ $entry->key }}')">Mark returned</x-ui.button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state icon="check-circle" title="No papers out">{{ $search !== '' || $categoryId ? 'No vehicle matches these filters.' : 'No paper has the status “Issued”.' }}</x-ui.empty-state></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>

            <x-ui.card title="History" icon="clipboard">
                @if ($history === [])
                    <p class="text-sm text-ink-subtle">Issues recorded here appear in this list, with when the papers came back.</p>
                @else
                    <div class="-mx-5 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-left text-xs text-ink-subtle">
                                <tr><th class="px-5 py-2 font-medium">Vehicle</th><th class="py-2 font-medium">Papers</th><th class="py-2 font-medium">To</th><th class="py-2 font-medium">Issued</th><th class="px-5 py-2 font-medium">Returned</th></tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($history as $h)
                                    <tr wire:key="h-{{ $h->id }}">
                                        <td class="px-5 py-2 tabular-nums">{{ $rc[$h->vehicle_id] ?? '#'.$h->vehicle_id }}</td>
                                        <td class="py-2">{{ $paperList($h->papers) }}</td>
                                        <td class="py-2">
                                            {{ $h->issued_to ?? 'Not recorded' }}
                                            <span class="block text-xs text-ink-subtle">{{ $h->issued_mobile ?? '' }}{{ $h->purpose ? ($h->issued_mobile ? ' · ' : '').$h->purpose : '' }}</span>
                                            @if ($h->file)<a href="{{ route('documents.file', ['issue' => $h->id]) }}" target="_blank" rel="noopener" class="text-xs text-primary-700 hover:underline dark:text-primary-300">Receipt</a>@endif
                                        </td>
                                        <td class="py-2 tabular-nums">{{ $fmt($h->issued_on) }}<span class="block text-xs text-ink-subtle">{{ $h->issued_by ? ($staff[$h->issued_by] ?? '') : '' }}</span></td>
                                        <td class="px-5 py-2 tabular-nums">
                                            @if ($h->returned_on){{ $fmt($h->returned_on) }}<span class="block text-xs text-ink-subtle">{{ $h->returned_by ? ($staff[$h->returned_by] ?? '') : '' }}</span>
                                            @else<x-ui.badge tone="warning" dot>Out</x-ui.badge>@endif
                                            @if ($h->note)<span class="block max-w-xs text-xs text-ink-subtle">{{ $h->note }}</span>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
        </div>

        <x-slot:aside>
            <x-ui.card title="Hand papers out" icon="file-text">
                <form wire:submit="issue" class="grid gap-4">
                    <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required>
                        <x-ui.select id="vehicleId" name="vehicleId" wire:model.live="vehicleId" placeholder="Select vehicle" :options="$vehicles" />
                    </x-ui.field>
                    @if ($selectedOut !== [])
                        <x-ui.alert tone="info">{{ $paperList($selectedOut) }} {{ count($selectedOut) === 1 ? 'is' : 'are' }} already out for this vehicle; mark {{ count($selectedOut) === 1 ? 'it' : 'them' }} returned before issuing again.</x-ui.alert>
                    @endif
                    <fieldset>
                        <legend class="text-sm font-medium text-ink">Papers <span class="text-red-600">*</span></legend>
                        <div class="mt-2 flex flex-wrap gap-4">
                            @foreach ($papers as $paper => $meta)
                                <label class="inline-flex items-center gap-2 text-sm text-ink">
                                    <input type="checkbox" value="{{ $paper }}" wire:model="issuePapers" @disabled(in_array($paper, $selectedOut, true)) class="h-4 w-4 rounded border-line text-primary-600 focus:ring-primary-500"> {{ $meta['label'] }}
                                </label>
                            @endforeach
                        </div>
                        @error('issuePapers')<p class="mt-1 text-xs text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </fieldset>
                    <x-ui.field label="Issued to" for="issuedTo" name="issuedTo" required>
                        <x-ui.input id="issuedTo" name="issuedTo" wire:model="issuedTo" maxlength="111" placeholder="Who takes the papers" />
                    </x-ui.field>
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.field label="Mobile" for="mobile" name="mobile">
                            <x-ui.input id="mobile" name="mobile" wire:model="mobile" inputmode="numeric" maxlength="14" placeholder="10 digits" />
                        </x-ui.field>
                        <x-ui.field label="Issue date" for="issuedOn" name="issuedOn" required>
                            <x-ui.input id="issuedOn" name="issuedOn" type="date" wire:model="issuedOn" :max="now()->toDateString()" />
                        </x-ui.field>
                    </div>
                    <x-ui.field label="Purpose" for="purpose" name="purpose">
                        <x-ui.input id="purpose" name="purpose" wire:model="purpose" maxlength="255" placeholder="e.g. Permit renewal at RTO Ropar" />
                    </x-ui.field>
                    <x-ui.field label="Receiving document" for="file" name="file">
                        <x-ui.file-drop id="file" model="file" :hint="'Optional. PDF, JPG or PNG, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                    </x-ui.field>
                    <x-ui.button type="submit" icon="check" wire:loading.attr="disabled" wire:target="issue,file">Issue papers</x-ui.button>
                </form>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.modal name="mark-returned" title="Mark papers returned?" width="max-w-md">
        @if ($returning)
            <p class="text-sm text-ink-muted">
                {{ $paperList($returning->papers) }} of <strong class="text-ink">{{ $returning->rc_number }}</strong> go back to “At office”, here and in the old system.
            </p>
            <div class="mt-4">
                <x-ui.field label="Returned on" for="returnedOn" name="returnedOn" required>
                    <x-ui.input id="returnedOn" name="returnedOn" type="date" wire:model="returnedOn" :max="now()->toDateString()" />
                </x-ui.field>
            </div>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'mark-returned')">Cancel</x-ui.button>
            <x-ui.button wire:click="markReturned" wire:loading.attr="disabled">Mark returned</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
