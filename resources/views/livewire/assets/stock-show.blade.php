@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Asset Management' => route('managements.show', '9'), 'Stock' => route('assets.index'), $about['asset'] => null]"
                      :title="$about['asset'].' at '.$about['academy']"
                      :description="$about['type'].($row->room ? ' · room '.$row->room : '').' · last '.strtolower($about['action']).' on '.$about['date'].'.'">
        @if ($canEdit)
            <x-ui.button variant="secondary" icon="wrench" :href="route('assets.edit', $row->asset_inventory_id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.with-aside>
        <div class="space-y-5">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.card>
                    <p class="text-sm text-ink-subtle">In stock</p>
                    <p class="text-3xl font-semibold tabular-nums text-ink">{{ $n($row->quantity) }} <span class="text-base font-normal text-ink-subtle">{{ $about['unit'] }}</span></p>
                </x-ui.card>
                <x-ui.card>
                    <p class="text-sm text-ink-subtle">Cost (last entered)</p>
                    <p class="text-3xl font-semibold tabular-nums text-ink">{{ $row->cost !== '' && $row->cost !== null ? $row->cost : 'NA' }}</p>
                </x-ui.card>
                <x-ui.card>
                    <p class="text-sm text-ink-subtle">Entries</p>
                    <p class="text-3xl font-semibold tabular-nums text-ink">{{ count($history) }}</p>
                </x-ui.card>
            </div>

            <x-ui.table>
                <x-slot:toolbar><h2 class="text-sm font-semibold text-ink">History</h2>
                    <span class="ml-auto text-xs text-ink-subtle">Oldest first; the date is the one entered, else the day it was recorded</span>
                </x-slot:toolbar>
                <thead><tr>
                    <th scope="col" class="w-12">#</th><th scope="col">Date</th><th scope="col">Action</th>
                    <th scope="col" class="text-right">Opening</th><th scope="col" class="text-right">Quantity</th><th scope="col" class="text-right">Balance</th>
                    <th scope="col" class="text-right">Cost</th><th scope="col">Remarks</th>
                </tr></thead>
                <tbody>
                    @forelse ($history as $line)
                        <tr wire:key="line-{{ $line['id'] }}">
                            <td class="tabular-nums text-ink-subtle">{{ $loop->iteration }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $line['date'] }}</td>
                            <td class="whitespace-nowrap"><x-ui.badge :tone="$line['action'] === 'Scrap' ? 'danger' : ($line['action'] === 'Shifted' ? 'warning' : 'success')">{{ $line['action'] }}</x-ui.badge></td>
                            <td class="text-right tabular-nums text-ink-muted">{{ $n($line['opening']) }}</td>
                            <td class="text-right tabular-nums">{{ $line['action'] === 'Received' ? '+' : '−' }}{{ $n($line['value']) }}</td>
                            <td class="text-right tabular-nums font-medium">{{ $n($line['balance']) }}</td>
                            <td class="text-right tabular-nums text-ink-muted">{{ $line['cost'] }}</td>
                            <td class="text-ink-muted">{{ $line['remarks'] ?: '—' }}@if ($line['transfer']) <span class="block text-xs text-ink-subtle">{{ $line['transfer'] }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-ui.empty-state icon="package" title="No history">Nothing is recorded for this row.</x-ui.empty-state></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </div>

        <x-slot:aside>
            @if ($canMove)
                <x-ui.card title="Record a movement" icon="package">
                    <form wire:submit="move" class="grid gap-4">
                        <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Movement">
                            @foreach (['receive' => 'Receive', 'scrap' => 'Scrap', 'shift' => 'Shift'] as $value => $label)
                                <label @class(['inline-flex cursor-pointer items-center gap-2 rounded-md border px-3 py-1.5 text-sm', 'border-gold-400 bg-gold-50 text-ink dark:bg-gold-400/10' => $action === $value, 'border-line text-ink-muted hover:bg-surface-muted' => $action !== $value])>
                                    <input type="radio" name="action" value="{{ $value }}" wire:model.live="action" class="sr-only"> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        @if ($action === 'shift')
                            <x-ui.field label="To academy" for="toAcademy" name="toAcademy" required hint="It is added to that academy's stock of this asset.">
                                <x-ui.select id="toAcademy" name="toAcademy" wire:model="toAcademy" placeholder="Select academy" :options="$destinations" />
                            </x-ui.field>
                        @endif
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.field label="Quantity" for="quantity" name="quantity" required :hint="$action === 'receive' ? null : 'At most '.$n($row->quantity).'.'">
                                <x-ui.input id="quantity" name="quantity" wire:model="quantity" inputmode="decimal" />
                            </x-ui.field>
                            <x-ui.field label="Cost" for="cost" name="cost" required>
                                <x-ui.input id="cost" name="cost" wire:model="cost" inputmode="decimal" />
                            </x-ui.field>
                        </div>
                        <x-ui.field label="Date" for="date" name="date">
                            <x-ui.input id="date" name="date" type="date" wire:model="date" max="{{ now()->toDateString() }}" />
                        </x-ui.field>
                        <x-ui.field label="Remarks" for="remarks" name="remarks">
                            <x-ui.input id="remarks" name="remarks" wire:model="remarks" maxlength="111" />
                        </x-ui.field>
                        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="move">{{ ['receive' => 'Record receipt', 'scrap' => 'Record scrap', 'shift' => 'Shift'][$action] ?? 'Save' }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card title="How it adds up" icon="info">
                <p class="text-sm text-ink-muted">Each entry starts from the quantity in stock (opening), adds what is received or takes away what is scrapped or shifted, and leaves the balance. Stock never goes below zero; a shift adds the same quantity to the other academy.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
