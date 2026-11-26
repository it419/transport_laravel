@php
    $groups = ['service' => 'Service', 'greasing' => 'Greasing', 'washing' => 'Washing'];
    $inputClass = 'block h-9 w-full min-w-[5.5rem] rounded-md border border-line bg-surface px-2 text-right text-sm tabular-nums text-ink focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:bg-surface-muted';
@endphp
{{-- Unsaved changes: typed intervals (Alpine sees them first) or an "apply to all" (the server's $unsaved). --}}
<div class="space-y-5"
     x-data="{ typed: false, get dirty() { return this.typed || $wire.unsaved } }"
     x-on:input="if ($event.target.closest('[data-intervals]')) typed = true"
     x-on:schedule-clean.window="typed = false"
     x-on:change.capture="if ($event.target.id === 'categoryId' && dirty && ! confirm('Your changes to this category are not saved. Switch category and lose them?')) { $event.stopImmediatePropagation(); $event.target.value = $wire.categoryId ?? '' }"
     x-on:beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = '' }">
    <x-ui.page-header :breadcrumbs="['Fleet' => null, 'Service Schedule' => null]" title="Service schedule"
                      description="How often each vehicle is serviced, greased and washed, in km and in days. The due lists count from the last bill of each kind.">
        @if ($canSave && $vehicles !== [])
            <x-ui.button icon="check" wire:click="save" wire:loading.attr="disabled" wire:target="save">Save schedule</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <x-ui.card class="xl:col-span-1">
            <x-ui.field label="Vehicle category" for="categoryId">
                <x-ui.select id="categoryId" wire:model.live="categoryId" placeholder="Choose a vehicle category" :options="$categories" />
            </x-ui.field>
        </x-ui.card>
        @if ($categoryId !== null)
            <x-ui.card>
                <p class="text-sm text-ink-muted"><span class="text-2xl font-semibold tabular-nums text-ink">{{ count($vehicles) }}</span> vehicles</p>
                <p class="mt-1 text-xs text-ink-subtle">Active, approved, not on hold.</p>
            </x-ui.card>
            <x-ui.card>
                <p class="text-sm text-ink-muted"><span @class(['text-2xl font-semibold tabular-nums', 'text-amber-700 dark:text-amber-300' => $unset > 0, 'text-ink' => $unset === 0])>{{ $unset }}</span> with no schedule</p>
                <p class="mt-1 text-xs text-ink-subtle">They appear in no due list until an interval is set.</p>
            </x-ui.card>
            <x-ui.card>
                <p class="text-sm text-ink-muted">Overdue now in this category</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($groups as $type => $label)
                        @if ($canSeeDue($type))
                            <a href="{{ route('service.due', ['type' => $type, 'category' => $categoryId, 'due' => 'overdue']) }}" class="rounded-md border border-line px-2 py-1 text-xs hover:bg-surface-muted">{{ $label }} <span class="font-semibold tabular-nums">{{ $overdue[$type] }}</span></a>
                        @else
                            <span class="rounded-md border border-line px-2 py-1 text-xs text-ink-muted">{{ $label }} <span class="font-semibold tabular-nums">{{ $overdue[$type] }}</span></span>
                        @endif
                    @endforeach
                </div>
            </x-ui.card>
        @endif
    </div>

    @if ($categoryId === null)
        <x-ui.card>
            <x-ui.empty-state icon="wrench" title="Choose a vehicle category">The category's vehicles are listed with their intervals, ready to edit.</x-ui.empty-state>
        </x-ui.card>
    @elseif ($vehicles === [])
        <x-ui.card><x-ui.empty-state icon="bus" title="No vehicles in this category">Only active, approved vehicles that are not on hold are listed.</x-ui.empty-state></x-ui.card>
    @else
        <x-ui.table>
            <thead>
                <tr>
                    <th scope="col" rowspan="2" class="w-12 align-bottom">#</th>
                    <th scope="col" rowspan="2" class="align-bottom">Vehicle</th>
                    @foreach ($groups as $label)
                        <th scope="colgroup" colspan="2" class="border-l border-line text-center">{{ $label }}</th>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($groups as $type => $label)
                        <th scope="col" class="border-l border-line text-right">Every km</th>
                        <th scope="col" class="text-right">Every days</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @if ($canSave)
                    {{-- SS5: type once, apply to every vehicle of the category; saved only with "Save schedule". --}}
                    <tr class="bg-surface-muted/60">
                        <td></td>
                        <td class="text-xs font-medium text-ink-muted">Apply to all {{ count($vehicles) }}</td>
                        @foreach (\App\Queries\ServiceSchedule\ServiceScheduleQuery::INTERVALS as $i => $column)
                            <td @class(['border-l border-line' => $i % 2 === 0])>
                                <div class="flex items-center gap-1">
                                    <input type="number" min="0" wire:model="fill.{{ $column }}" class="{{ $inputClass }}" aria-label="Value for every vehicle: {{ str_replace('_', ' ', $column) }}">
                                    <button type="button" wire:click="applyToAll('{{ $column }}')" class="rounded-md border border-line px-2 py-1.5 text-xs font-medium text-ink hover:bg-surface" title="Fill this column for every vehicle">All</button>
                                </div>
                            </td>
                        @endforeach
                    </tr>
                @endif
                @foreach ($vehicles as $vehicle)
                    @php($noneSet = collect(\App\Queries\ServiceSchedule\ServiceScheduleQuery::INTERVALS)->every(fn ($c) => $vehicle->{$c} === null))
                    <tr wire:key="vehicle-{{ $vehicle->vehicle_id }}">
                        <td class="tabular-nums text-ink-subtle">{{ $loop->iteration }}</td>
                        <td>
                            <div class="flex items-center gap-2">
                                <span class="font-medium tabular-nums">{{ $vehicle->rc_number }}</span>
                                @if ($noneSet)<x-ui.badge tone="warning" dot>Not set</x-ui.badge>@endif
                            </div>
                            <p class="text-xs text-ink-subtle">{{ $vehicle->maker_model ?: '—' }}@if ($vehicle->manufacturing_date) · {{ substr((string) $vehicle->manufacturing_date, 0, 4) }}@endif</p>
                        </td>
                        @foreach (\App\Queries\ServiceSchedule\ServiceScheduleQuery::INTERVALS as $i => $column)
                            <td @class(['border-l border-line' => $i % 2 === 0])>
                                <input data-intervals type="number" min="0" wire:model="intervals.{{ $vehicle->vehicle_id }}.{{ $column }}" @disabled(! $canSave)
                                       class="{{ $inputClass }} @error('intervals.'.$vehicle->vehicle_id.'.'.$column) border-red-500 @enderror"
                                       aria-label="{{ $vehicle->rc_number }}: {{ str_replace('_', ' ', $column) }}">
                                @error('intervals.'.$vehicle->vehicle_id.'.'.$column)<p class="mt-1 text-xs text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
        @if ($canSave)
            <div class="flex justify-end">
                <x-ui.button icon="check" wire:click="save" wire:loading.attr="disabled" wire:target="save">Save schedule</x-ui.button>
            </div>
        @endif
    @endif
</div>
