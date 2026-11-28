<div class="space-y-5">
    <x-ui.page-header banner icon="arrow-right"
                      :breadcrumbs="['People' => null, 'Conductor Management' => route('managements.show', '2'), 'Discontinued' => route('conductor.discontinued'), 'Continue' => null]"
                      :title="'Continue '.($c->conductor_name ?: 'conductor')"
                      description="He is back at once with his new papers, waiting for approval; the vehicle is assigned when he is approved." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="How he comes back" for="mode" name="mode" required>
                        <x-ui.select id="mode" name="mode" wire:model.live="mode" :options="['new' => 'New: on a free vehicle', 'replace' => 'Replace a conductor']" />
                    </x-ui.field>
                    <x-ui.field :label="$mode === 'replace' ? 'Conductor replaced' : 'Vehicle'" for="target" name="target" required>
                        <x-ui.select id="target" name="target" wire:model="target" :placeholder="$options === [] ? 'Nothing is offered' : 'Select'"
                                     :options="collect($options)->mapWithKeys(fn ($o) => $mode === 'replace' ? [$o['id'] => $o['name'].' · '.$o['rc_number']] : [$o['vehicle_id'] => $o['rc_number'].($o['sub_type_name'] ? ' · '.$o['sub_type_name'] : '')])->all()" />
                    </x-ui.field>
                </div>
                <x-ui.field label="Remarks" for="remarks" name="remarks" required>
                    <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="3" maxlength="1000" />
                </x-ui.field>
                <div class="grid gap-4 lg:grid-cols-3">
                    @foreach ($docs as $column => [$label, , $imageOnly])
                        <x-ui.field :label="$label" :for="'doc-'.$column" :name="'documents.'.$column" required>
                            @php($pdfOnly = in_array($column, \App\Services\Continue\ContinueRequests::TYPES['conductor']['pdf_only'], true))
                            <x-ui.file-drop :id="'doc-'.$column" :model="'documents.'.$column" :accept="$pdfOnly ? '.pdf' : ($imageOnly ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png')" :hint="$pdfOnly ? 'PDF only.' : ($imageOnly ? 'JPG or PNG.' : 'PDF, JPG or PNG.')" />
                        </x-ui.field>
                    @endforeach
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('conductor.discontinued')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,documents">Continue and send for approval</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="When he left" icon="clipboard">
                <dl class="grid gap-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-subtle">Reason</dt><dd class="text-right text-ink">{{ $previous['reason'] ?? 'No reason recorded' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-subtle">Date</dt><dd class="text-right tabular-nums text-ink">{{ $previous['discontinue_date'] ? \Illuminate\Support\Carbon::parse($previous['discontinue_date'])->format('d-m-Y') : '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-subtle">Academy</dt><dd class="text-right text-ink">{{ $c->academy ?? 'NA' }}</dd></div>
                </dl>
            </x-ui.card>
            <x-ui.card title="What is offered" icon="info">
                <ul class="list-disc space-y-1 pl-4 text-sm text-ink-muted">
                    <li>New: active contract vehicles of his academy that carry a conductor and have none (or an inactive one).</li>
                    <li>Replace: an approved conductor on a vehicle of his academy.</li>
                    <li>A vehicle or person another pending request has chosen is not offered.</li>
                </ul>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
