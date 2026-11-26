@php
    use App\Queries\RouteAssign\RouteAssignQuery;
    use App\Support\Name;
    use Illuminate\Support\Carbon;
    $person = fn (?string $name) => trim((string) $name) !== '' ? Name::display($name) : '—';
    $actions = ['assigned' => 'Assigned', 'moved' => 'Moved here', 'replaced' => 'Replaced', 'unassigned' => 'Taken off', 'removed' => 'Route removed'];
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Routes & Students' => null, 'Route Assign Management' => route('managements.show', '53'), 'Vehicle routes' => route('routeassign.index'), trim($r->route_name) => null]"
                      :title="trim($r->route_name)" :description="($r->academy_name ?: '—').' · '.($r->type_name ?: '—')">
        @if ($active)
            <x-ui.button variant="secondary" icon="wrench" :href="route('routeassign.edit', $r->id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    @unless ($active)
        <x-ui.alert tone="warning" title="This route is removed">Its history is kept below.</x-ui.alert>
    @endunless

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <x-ui.card title="Vehicle on this route" icon="bus">
                @forelse ($vehicles as $v)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line py-2 last:border-0" wire:key="on-{{ $v['vehicle_id'] }}">
                        <span class="font-medium tabular-nums">{{ $v['rc_number'] }}</span>
                        @if ($active)
                            <span class="flex gap-2">
                                <x-ui.button size="sm" variant="secondary" wire:click="startReplace({{ $v['vehicle_id'] }})">Replace</x-ui.button>
                                <x-ui.button size="sm" variant="secondary" wire:click="startUnassign({{ $v['vehicle_id'] }})">Take off</x-ui.button>
                            </span>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-ink-subtle">No vehicle on this route.</p>
                @endforelse

                @if ($active && $vehicles === [])
                    <form wire:submit="assign" class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                        <x-ui.field label="Assign a vehicle" for="vehicleId" name="vehicleId">
                            <x-ui.select id="vehicleId" name="vehicleId" wire:model.live="vehicleId" placeholder="Vehicles of this academy" :options="$choices" />
                        </x-ui.field>
                        <x-ui.field label="Remarks" for="assign-remarks" name="remarks">
                            <x-ui.input id="assign-remarks" name="remarks" wire:model="remarks" maxlength="500" />
                        </x-ui.field>
                        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="assign">{{ $confirmMove ? 'Yes, move it here' : 'Assign' }}</x-ui.button>
                    </form>
                    @if ($confirmMove)
                        <x-ui.alert tone="warning" class="mt-3" title="This vehicle is on another route">Press "Yes, move it here" to take it off that route and put it on this one.</x-ui.alert>
                    @endif
                @endif
            </x-ui.card>

            <x-ui.card title="Route" icon="route">
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-subtle">Academy</dt><dd class="text-ink">{{ $r->academy_name ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Zone</dt><dd class="text-ink">{{ $r->zone_name ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Vehicle type</dt><dd class="text-ink">{{ $r->type_name ?: '—' }}</dd></div>
                    <div><dt class="text-ink-subtle">Reason</dt><dd class="text-ink">{{ RouteAssignQuery::REASONS[$r->reason] ?? ($r->reason ?: '—') }}</dd></div>
                    <div><dt class="text-ink-subtle">Added by</dt><dd class="text-ink">{{ $person($r->added_by_name) }}{{ $r->created_at ? ', '.Carbon::parse($r->created_at)->format('d M Y') : '' }}</dd></div>
                    <div>
                        <dt class="text-ink-subtle">Document</dt>
                        <dd class="text-ink">
                            @if ($documentHere)
                                <a href="{{ route('routeassign.document', $r->id) }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline dark:text-primary-300">Open document</a>
                            @else
                                {{ $r->route_document ? $r->route_document.' is missing from the file store.' : 'None' }}
                            @endif
                        </dd>
                    </div>
                    @if ($r->remarks)
                        <div class="sm:col-span-3"><dt class="text-ink-subtle">Remarks</dt><dd class="whitespace-pre-line text-ink">{{ $r->remarks }}</dd></div>
                    @endif
                </dl>
            </x-ui.card>
        </div>

        <div class="space-y-5">
            <x-ui.card title="History" icon="clipboard" info="Changes made from this page. Changes made from the vehicle screens of the old system are not listed here.">
                @if ($history === [])
                    <p class="text-sm text-ink-subtle">No changes recorded yet.</p>
                @else
                    <ol class="space-y-3">
                        @foreach ($history as $h)
                            <li class="text-sm" wire:key="h-{{ $loop->index }}">
                                <div class="font-medium text-ink">{{ $actions[$h['action']] ?? $h['action'] }}
                                    <span class="font-normal tabular-nums text-ink-muted">{{ trim(($h['old'] ?? '').($h['old'] && $h['new'] ? ' → ' : '').($h['new'] ?? '')) }}</span></div>
                                @if ($h['remarks'])<p class="text-ink-muted">{{ $h['remarks'] }}</p>@endif
                                <div class="text-xs text-ink-subtle">{{ $person($h['by']) }} · {{ Carbon::parse($h['at'])->format('d M Y, H:i') }}</div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-ui.card>

            @if ($isAdmin && $active)
                <x-ui.card title="Remove route" icon="x-circle">
                    <p class="text-sm text-ink-muted">The route is marked removed and its vehicle taken off. The history is kept.</p>
                    <x-ui.button class="mt-3" size="sm" variant="danger" x-on:click="$dispatch('open-modal', 'remove-route')">Remove route</x-ui.button>
                </x-ui.card>
            @endif
        </div>
    </div>

    <x-ui.modal name="replace-vehicle" title="Replace the vehicle" width="max-w-md">
        <div class="grid gap-4">
            <x-ui.field label="New vehicle" for="replace-vehicle" name="vehicleId" required hint="Vehicles of this academy that are not on a route.">
                <x-ui.select id="replace-vehicle" name="vehicleId" wire:model="vehicleId" placeholder="Select vehicle" :options="$free" />
            </x-ui.field>
            <x-ui.field label="Remarks" for="replace-remarks" name="remarks">
                <x-ui.input id="replace-remarks" name="remarks" wire:model="remarks" maxlength="500" />
            </x-ui.field>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'replace-vehicle')">Cancel</x-ui.button>
            <x-ui.button wire:click="replace" wire:loading.attr="disabled">Replace</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal name="unassign-vehicle" title="Take the vehicle off this route?" width="max-w-md">
        <x-ui.field label="Remarks" for="unassign-remarks" name="remarks">
            <x-ui.input id="unassign-remarks" name="remarks" wire:model="remarks" maxlength="500" />
        </x-ui.field>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'unassign-vehicle')">Cancel</x-ui.button>
            <x-ui.button variant="danger" wire:click="unassign" wire:loading.attr="disabled">Take off</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @if ($isAdmin)
        <x-ui.modal name="remove-route" title="Remove this route?" width="max-w-md">
            <p class="text-sm text-ink-muted">The route is marked removed and its vehicle taken off this route. The old system shows it as removed too.</p>
            <x-ui.field class="mt-3" label="Why" for="remove-remarks" name="remarks">
                <x-ui.input id="remove-remarks" name="remarks" wire:model="remarks" maxlength="500" />
            </x-ui.field>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'remove-route')">Cancel</x-ui.button>
                <x-ui.button variant="danger" wire:click="remove" wire:loading.attr="disabled">Remove route</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
