<div class="space-y-5">
    <x-ui.page-header banner icon="map-pin" :breadcrumbs="['Routes & Students' => null, 'Map Management' => route('managements.show', '39'), 'GPS access' => route('gps.access.index'), ($editing ? 'Edit' : 'Give') => null]"
                      :title="$editing ? 'Edit GPS access' : 'Give GPS access'"
                      description="Saving replaces what the staff member had: all vehicles, or exactly the vehicles ticked." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                <x-ui.field label="Staff member" :for="$editing ? 'staffId' : 'staffSearch'" name="staffId" required>
                    @if ($editing)
                        <x-ui.input id="staffId" :value="$staffName" readonly disabled />
                    @else
                        <x-ui.search-select id="staffSearch" name="staffId" search="staffSearch" choose="chooseStaff"
                            :chosen="$staffChosen" :results="$staffResults" placeholder="Type a name or employee ID" />
                    @endif
                </x-ui.field>

                <label class="flex items-start gap-3 rounded-lg border border-line p-3">
                    <input type="checkbox" wire:model.live="full" class="mt-0.5 h-4 w-4 rounded border-line-strong text-primary-600">
                    <span><span class="block text-sm font-medium text-ink">All vehicles</span><span class="text-xs text-ink-muted">Sees every GPS vehicle, including ones added later.</span></span>
                </label>

                @unless ($full)
                    <div class="grid gap-3">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="w-full sm:w-56"><x-ui.select wire:model.live="academy" placeholder="All academies" :options="$academies" aria-label="Academy" /></div>
                            <div class="w-full sm:w-56"><x-ui.input icon="search" type="search" placeholder="Search RC…" wire:model.live.debounce.300ms="search" aria-label="Search vehicles" /></div>
                            <span class="ml-auto text-sm text-ink-muted">{{ count($vehicleIds) }} chosen</span>
                        </div>
                        @error('vehicleIds')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
                        @foreach ($errors->get('vehicleIds.*') as $messages)
                            <x-ui.alert tone="danger">{{ $messages[0] }}</x-ui.alert>
                            @break
                        @endforeach
                        <div class="grid max-h-[28rem] grid-cols-1 gap-1 overflow-y-auto rounded-lg border border-line p-2 sm:grid-cols-2 xl:grid-cols-3">
                            @forelse ($shown as $vehicle)
                                <label wire:key="veh-{{ $vehicle->vehicle_id }}" class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-surface-muted">
                                    <input type="checkbox" value="{{ $vehicle->vehicle_id }}" wire:model.live="vehicleIds" class="h-4 w-4 rounded border-line-strong text-primary-600">
                                    <span class="font-medium tabular-nums text-ink">{{ $vehicle->rc_number }}</span>
                                    <span class="truncate text-xs text-ink-subtle">{{ $vehicle->academy }}</span>
                                </label>
                            @empty
                                <p class="col-span-full p-3 text-sm text-ink-muted">No vehicle matches.</p>
                            @endforelse
                        </div>
                    </div>
                @endunless

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('gps.access.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">Save GPS access</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Will see" icon="eye">
                @if ($full)
                    <p class="text-sm text-ink">Every GPS vehicle.</p>
                @elseif ($selectedRows === [])
                    <p class="text-sm text-ink-muted">No vehicle yet. Tick the vehicles this person looks after.</p>
                @else
                    <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ count($selectedRows) }}</span> {{ count($selectedRows) === 1 ? 'vehicle' : 'vehicles' }}</p>
                    <ul class="mt-3 max-h-80 divide-y divide-line overflow-y-auto rounded-lg border border-line">
                        @foreach ($selectedRows as $vehicle)
                            <li class="flex items-center justify-between gap-2 px-3 py-1.5 text-sm"><span class="tabular-nums text-ink">{{ $vehicle->rc_number }}</span><span class="truncate text-xs text-ink-subtle">{{ $vehicle->academy }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
