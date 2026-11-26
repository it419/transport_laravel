@php
    $papersMeta = \App\Queries\Documents\DocumentQuery::PAPERS;
    $expiryColumn = \App\Queries\Documents\DocumentQuery::EXPIRY;
    $selectClass = 'block h-9 w-full min-w-[11rem] rounded-md border border-line bg-surface px-2 text-sm text-ink focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30';
    $date = fn (?string $d) => ($c = \App\Queries\Documents\DocumentQuery::date($d)) ? $c->format('d-m-Y') : null;
@endphp
{{-- Unsaved changes: changed selects (Alpine sees them first) or an "apply to all" (the server's $unsaved). --}}
<div class="space-y-5"
     x-data="{ changed: false, downloading: false, get dirty() { return this.changed || $wire.unsaved } }"
     x-on:change="if ($event.target.closest('[data-paper]')) changed = true"
     x-on:documents-clean.window="changed = false"
     x-on:change.capture="if ($event.target.id === 'categoryId' && dirty && ! confirm('Your changes to this category are not saved. Switch category and lose them?')) { $event.stopImmediatePropagation(); $event.target.value = $wire.categoryId ?? '' }"
     x-on:beforeunload.window="if (dirty && ! downloading) { $event.preventDefault(); $event.returnValue = '' }">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Document Management' => null, 'Vehicle documents' => null]" title="Vehicle documents"
                      description="Where each vehicle's RC, permit and fitness papers are. Choose a category, set the status of each paper, then save.">
        @if ($canIssued)
            <x-ui.button variant="secondary" icon="file-text" :href="route('documents.issued')">Papers issued out</x-ui.button>
        @endif
        @if ($canExport)
            <x-ui.button variant="secondary" icon="file-text" :href="route('documents.export', array_filter(['category' => $categoryId]))" x-on:click="downloading = true; setTimeout(() => downloading = false, 2000)">Export CSV</x-ui.button>
        @endif
        @if ($vehicles !== [])
            <x-ui.button icon="check" wire:click="save" wire:loading.attr="disabled" wire:target="save">Save documents</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
        <x-ui.card>
            <x-ui.field label="Vehicle category" for="categoryId">
                <x-ui.select id="categoryId" wire:model.live="categoryId" placeholder="Choose a vehicle category" :options="$categories" />
            </x-ui.field>
        </x-ui.card>
        @if ($categoryId !== null)
            @foreach ($papersMeta as $paper => $meta)
                <x-ui.card>
                    <p class="text-sm font-medium text-ink">{{ $meta['label'] }}</p>
                    <dl class="mt-2 space-y-1 text-xs">
                        @foreach ($figures[$paper] ?? [] as $label => $count)
                            <div class="flex justify-between gap-2"><dt class="text-ink-muted">{{ $label }}</dt><dd class="tabular-nums text-ink">{{ $count }}</dd></div>
                        @endforeach
                    </dl>
                </x-ui.card>
            @endforeach
            <x-ui.card>
                <p class="text-sm text-ink-muted"><span @class(['text-2xl font-semibold tabular-nums', 'text-red-700 dark:text-red-300' => $expired > 0, 'text-ink' => $expired === 0])>{{ $expired }}</span> held after expiry</p>
                <p class="mt-1 text-xs text-ink-subtle">Permits or fitness certificates at the office (or as photocopy) whose valid-up-to date has passed.</p>
                @if ($twoRows > 0)
                    <p class="mt-2 border-t border-line pt-2 text-xs text-amber-700 dark:text-amber-300">{{ $twoRows }} {{ $twoRows === 1 ? 'vehicle has' : 'vehicles have' }} more than one record from the old system (marked below); the newest for this category, else the newest, is shown and saved.</p>
                @endif
            </x-ui.card>
        @endif
    </div>

    @if ($categoryId === null)
        <x-ui.card><x-ui.empty-state icon="file-text" title="Choose a vehicle category">Its active vehicles are listed with the status of their RC, permit and fitness papers, ready to edit.</x-ui.empty-state></x-ui.card>
    @elseif ($vehicles === [])
        <x-ui.card><x-ui.empty-state icon="bus" title="No active vehicles in this category" /></x-ui.card>
    @else
        <x-ui.table>
            <thead>
                <tr>
                    <th scope="col" class="w-12">#</th>
                    <th scope="col">Vehicle</th>
                    @foreach ($papersMeta as $paper => $meta)
                        <th scope="col" class="border-l border-line">{{ $meta['label'] }}@if (isset($expiryColumn[$paper]))<span class="font-normal text-ink-subtle"> · valid up to</span>@endif</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                {{-- DM7: choose once, apply to every vehicle of the category; saved only with "Save documents". --}}
                <tr class="bg-surface-muted/60">
                    <td></td>
                    <td class="text-xs font-medium text-ink-muted">Apply to all {{ count($vehicles) }}</td>
                    @foreach ($papersMeta as $paper => $meta)
                        <td class="border-l border-line">
                            <div class="flex items-center gap-1">
                                <select wire:model="fill.{{ $paper }}" class="{{ $selectClass }}" aria-label="Status for every vehicle: {{ $meta['label'] }}">
                                    <option value="">Not set</option>
                                    @foreach ($statuses as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                                <button type="button" wire:click="applyToAll('{{ $paper }}')" class="rounded-md border border-line px-2 py-1.5 text-xs font-medium text-ink hover:bg-surface" title="Set this paper for every vehicle">All</button>
                            </div>
                        </td>
                    @endforeach
                </tr>
                @foreach ($vehicles as $vehicle)
                    <tr wire:key="doc-{{ $vehicle->vehicle_id }}">
                        <td class="tabular-nums text-ink-subtle">{{ $loop->iteration }}</td>
                        <td>
                            <span class="font-medium tabular-nums">{{ $vehicle->rc_number }}</span>
                            @if ($vehicle->rows > 1)<x-ui.badge tone="warning">{{ $vehicle->rows }} records</x-ui.badge>@endif
                            <p class="text-xs text-ink-subtle">{{ $vehicle->academy ?? '—' }}</p>
                        </td>
                        @foreach ($papersMeta as $paper => $meta)
                            @php($current = $vehicle->{$paper})
                            <td class="border-l border-line">
                                <select data-paper wire:model="papers.{{ $vehicle->vehicle_id }}.{{ $paper }}" class="{{ $selectClass }} @error('papers.'.$vehicle->vehicle_id.'.'.$paper) border-red-500 @enderror"
                                        aria-label="{{ $vehicle->rc_number }}: {{ $meta['label'] }}">
                                    <option value="">Not set</option>
                                    @foreach ($statuses as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                    @if ($current !== '' && ! isset($statuses[$current]))<option value="{{ $current }}">{{ \App\Queries\Documents\DocumentQuery::statusLabel($current) }}{{ $current === 'Not Applicable1' ? ' (as the old system saved it)' : ' (old value)' }}</option>@endif
                                </select>
                                @error('papers.'.$vehicle->vehicle_id.'.'.$paper)<p class="mt-1 text-xs text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                                @if (isset($expiryColumn[$paper]))
                                    @php($until = $date($vehicle->{$expiryColumn[$paper]}))
                                    <p @class(['mt-1 text-xs tabular-nums', 'font-medium text-red-700 dark:text-red-300' => isset($vehicle->expiry[$paper]), 'text-ink-subtle' => ! isset($vehicle->expiry[$paper])])>
                                        {{ isset($vehicle->expiry[$paper]) ? 'Expired on '.$until : ($until ? 'Valid up to '.$until : 'No date on the vehicle') }}
                                    </p>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
        <div class="flex justify-end">
            <x-ui.button icon="check" wire:click="save" wire:loading.attr="disabled" wire:target="save">Save documents</x-ui.button>
        </div>
    @endif
</div>
