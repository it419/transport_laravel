@php
    $set = collect($times)->filter(fn ($t) => $t['in'] !== '' || $t['out'] !== '')->count();
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Software Management' => route('managements.show', '46'), 'Shift timings' => null]" title="Shift timings"
                      description="When a role's shift starts and ends at each academy. Attendance uses these times; an empty time means no shift there." />

    <x-ui.with-aside>
        <x-ui.card>
            <div class="grid gap-5">
                <x-ui.field label="Role" for="role" name="role">
                    <x-ui.select id="role" name="role" wire:model.live="role" placeholder="Choose a role" :options="$roles" :value="$role" class="sm:max-w-sm" />
                </x-ui.field>

                @if (! $role)
                    <x-ui.empty-state icon="calendar-check" title="Choose a role">Its shift times at every academy appear here, ready to change.</x-ui.empty-state>
                @else
                    {{-- Fill many academies at once: the ones shown (after search), or only those still empty --}}
                    <div class="flex flex-wrap items-end gap-3 rounded-lg border border-line bg-surface-muted p-3">
                        <x-ui.field label="In" for="fillIn" name="fillIn" class="w-32">
                            <x-ui.input id="fillIn" name="fillIn" type="time" wire:model="fillIn" />
                        </x-ui.field>
                        <x-ui.field label="Out" for="fillOut" name="fillOut" class="w-32">
                            <x-ui.input id="fillOut" name="fillOut" type="time" wire:model="fillOut" />
                        </x-ui.field>
                        <x-ui.button variant="secondary" wire:click="fillEmpty">Fill empty</x-ui.button>
                        <x-ui.button variant="secondary" wire:click="fillAll">Fill all {{ count($academies) }} shown</x-ui.button>
                        <p class="basis-full text-xs text-ink-subtle">Fills the form only; nothing is saved until you press Save.</p>
                    </div>

                    <x-ui.table>
                        <x-slot:toolbar>
                            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search academies…" wire:model.live.debounce.300ms="search" aria-label="Search academies" /></div>
                            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
                        </x-slot:toolbar>
                        <thead>
                            <tr>
                                <th scope="col">Academy</th>
                                <th scope="col" class="w-40">In</th>
                                <th scope="col" class="w-40">Out</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($academies as $academy)
                                <tr wire:key="shift-{{ $role }}-{{ $academy['id'] }}">
                                    <td class="font-medium">
                                        {{ $academy['name'] }}
                                        @unless ($academy['active'])
                                            <x-ui.badge tone="neutral" class="ml-1">Inactive</x-ui.badge>
                                        @endunless
                                    </td>
                                    <td>
                                        <x-ui.input type="time" :name="'times.'.$academy['id'].'.in'" wire:model="times.{{ $academy['id'] }}.in" :aria-label="'In time at '.$academy['name']" />
                                        @error('times.'.$academy['id'].'.in')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                    </td>
                                    <td>
                                        <x-ui.input type="time" :name="'times.'.$academy['id'].'.out'" wire:model="times.{{ $academy['id'] }}.out" :aria-label="'Out time at '.$academy['name']" />
                                        @error('times.'.$academy['id'].'.out')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3"><x-ui.empty-state icon="search" title="No academy matches">Try another search.</x-ui.empty-state></td></tr>
                            @endforelse
                        </tbody>
                    </x-ui.table>

                    <div class="flex justify-end gap-2 border-t border-line pt-4">
                        <x-ui.button wire:click="save" wire:loading.attr="disabled" wire:target="save">Save shift timings</x-ui.button>
                    </div>
                @endif
            </div>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="{{ $roleName ?? 'Shift timings' }}" icon="calendar-check">
                @if ($role)
                    <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ $set }}</span> of {{ count($times) }} academies have a time</p>
                    <p class="mt-3 text-sm text-ink-muted">Only academies whose times you change are saved. Clearing both times removes the shift at that academy.</p>
                @else
                    <p class="text-sm text-ink-muted">Each role can have its own start and end time at every academy.</p>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
