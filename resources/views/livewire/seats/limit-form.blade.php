@php($area = \App\Livewire\Seats\SeatAccess::area($kind))
<div class="space-y-5">
    <x-ui.page-header banner icon="package"
                      :breadcrumbs="[$area => null, 'Seat Control' => route('managements.show', (string) $k['group']), $k['plural'] => route('seats.'.$kind.'.index'), ($limitId ? 'Edit' : 'Add') => null]"
                      :title="($limitId ? 'Edit ' : 'Add ').strtolower($k['label'])"
                      :description="'The most '.$k['what'].($kind === 'vehicle' ? ' and seats' : '').' an academy may have. One limit per academy.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                @if ($zoneCorrected)
                    <x-ui.alert tone="warning">This limit was saved with another zone than its academy's, so the old system never found it. The academy's own zone is chosen; saving puts it right.</x-ui.alert>
                @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Zone" for="zoneId" name="zoneId" required>
                        <x-ui.select id="zoneId" name="zoneId" wire:model.live="zoneId" placeholder="Select zone" :options="$zones" />
                    </x-ui.field>
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model.live="academyId" :placeholder="$zoneId ? 'Select academy' : 'Choose the zone first'" :options="$academies" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($k['fields'] as $field => $label)
                        <x-ui.field :label="'Most '.strtolower($label)" :for="$field" :name="'limits.'.$field" required>
                            <x-ui.input :id="$field" wire:model="limits.{{ $field }}" inputmode="numeric" />
                        </x-ui.field>
                    @endforeach
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('seats.'.$kind.'.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $limitId ? 'Save changes' : 'Add limit' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="This academy now" icon="chart">
                @if ($count)
                    <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ number_format($count['count']) }}</span> {{ $k['what'] }}
                        @if ($kind === 'vehicle')<span class="text-ink-muted">· {{ number_format($count['seats']) }} seats</span>@endif</p>
                    <p class="mt-2 text-xs text-ink-subtle">{{ $kind === 'vehicle' ? 'Active, approved trust and contract vehicles (private ones are left out).' : 'Active, approved '.$k['what'].'.' }} Counted now.</p>
                @else
                    <p class="text-sm text-ink-muted">Choose an academy to see how many {{ $k['what'] }} it has now.</p>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
