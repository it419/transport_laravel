<div class="space-y-5">
    <x-ui.page-header banner icon="alert-triangle" :breadcrumbs="['People' => null, 'Strike & Settlement' => route('strike.index'), ($settlementId ? 'Edit' : 'Record') => null]"
                      :title="$settlementId ? 'Edit strike' : 'Record a strike'"
                      description="Record a strike or stoppage at an academy. It stays Pending until it is marked resolved with a settlement document." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-5">
                <div class="grid gap-4 lg:grid-cols-[1fr_1fr_12rem]">
                    <x-ui.field label="Zone" for="zoneId" name="zoneId" required>
                        <x-ui.select id="zoneId" name="zoneId" wire:model.live="zoneId" placeholder="Select zone" :options="$zones" />
                    </x-ui.field>
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model.live="academyId" :placeholder="$zoneId ? 'Select academy' : 'Choose a zone first'" :options="$academies" :disabled="! $zoneId" />
                    </x-ui.field>
                    <x-ui.field label="Date" for="incidentDate" name="incidentDate" required>
                        <x-ui.input id="incidentDate" name="incidentDate" type="date" wire:model="incidentDate" :max="now()->toDateString()" />
                    </x-ui.field>
                </div>
                <x-ui.field label="Description" for="description" name="description" required>
                    <x-ui.textarea id="description" name="description" wire:model="description" rows="8" placeholder="Who stopped work, since when, what they are asking for, and which routes or vehicles are affected." />
                </x-ui.field>
                <x-ui.field label="Notice or document" for="document" name="document">
                    <x-ui.file-drop id="document" model="document" :current="$currentDocument"
                                    :hint="'Optional. PDF, JPG, PNG, Word or Excel, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'.($currentDocument ? ' Leave empty to keep the current file.' : '')" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('strike.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">{{ $settlementId ? 'Save changes' : 'Save strike' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Strike history" icon="clipboard">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ $history['total'] }}</span> {{ $history['total'] === 1 ? 'strike' : 'strikes' }} {{ $historyAt }} {{ $historyPlace }}</p>
                        @if ($history['pending'] > 0)
                            <x-ui.badge tone="warning" dot>{{ $history['pending'] }} pending</x-ui.badge>
                        @endif
                    </div>
                    @if ($history['recent'] === [])
                        <p class="mt-3 text-sm text-ink-subtle">None recorded yet.</p>
                    @else
                        <ul class="mt-4 space-y-3">
                            @foreach ($history['recent'] as $past)
                                <li wire:key="past-{{ $past['settlement_id'] }}">
                                    <a href="{{ route('strike.show', $past['settlement_id']) }}" class="group block rounded-lg border border-line p-3 transition-colors hover:border-line-strong hover:bg-surface-muted">
                                        <div class="flex items-center justify-between gap-2 text-xs">
                                            <span class="tabular-nums text-ink-subtle">{{ \Illuminate\Support\Carbon::parse($past['incident_date'])->format('d-M-Y') }}</span>
                                            @if ($past['resolved'])
                                                <x-ui.badge tone="success" dot>Resolved</x-ui.badge>
                                            @else
                                                <x-ui.badge tone="warning" dot>Pending</x-ui.badge>
                                            @endif
                                        </div>
                                        <p class="mt-1 line-clamp-2 text-sm text-ink">{{ $past['description'] }}</p>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @if ($academyId === null)
                    <p class="mt-4 border-t border-line pt-3 text-xs text-ink-subtle">Choose a zone and academy to narrow this down, so a repeat or a strike already recorded is easy to spot.</p>
                @endif
            </x-ui.card>

            <x-ui.card title="A useful record" icon="info">
                <ul class="space-y-2 text-sm text-ink-muted">
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Who stopped work: drivers, conductors, or both.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Their demand, in their words.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Routes or vehicles that did not run.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Attach the written notice if there is one.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
