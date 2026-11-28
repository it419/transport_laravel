@php($Q = \App\Queries\Conductor\ConductorQuery::class)
@php($approved = (int) $c->conductor_approval_status === 1)
@php($active = (int) $c->status === 1 && (int) $c->is_deleted !== 1)
@php($day = fn ($d) => $d && ! str_starts_with((string) $d, '0000') ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '—')
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Conductor Management' => route('managements.show', '2'), ($active ? 'Conductors' : 'Discontinued') => route($active ? 'conductor.index' : 'conductor.discontinued'), ($c->conductor_name ?: 'Conductor') => null]"
                      :title="$c->conductor_name ?: 'Conductor'"
                      :description="($c->academy ?? 'NA').' · '.($c->zone ?? 'NA').' · Aadhaar '.($c->conductor_adhaar_number ?: '—')">
        @if ($canApprove)
            @if ($approved)
                <x-ui.button variant="secondary" wire:click="confirmApproval(false)">Unapprove</x-ui.button>
            @else
                <x-ui.button icon="check" wire:click="confirmApproval(true)">Approve</x-ui.button>
            @endif
        @endif
        @if ($canContinue)
            <x-ui.button icon="arrow-right" :href="route('conductor.continue', $c->conductor_id)">Continue</x-ui.button>
        @endif
        @if ($canEdit)
            <x-ui.button variant="secondary" icon="wrench" :href="route('conductor.edit', $c->conductor_id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ((int) $c->is_deleted === 1)
        <x-ui.alert tone="danger">Deleted: {{ $c->delete_remark ?: 'no remark' }}.</x-ui.alert>
    @elseif ((int) $c->status !== 1)
        <x-ui.alert tone="warning">Discontinued on {{ $day($c->discontinue_date) }}: {{ $c->discontinue_reason ?: 'no reason recorded' }}.</x-ui.alert>
    @endif

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card title="Conductor" icon="user">
                <div class="mb-4"><x-ui.badge :tone="$approved ? 'success' : 'warning'" dot>{{ $Q::approvalLabel($c->conductor_approval_status) }}</x-ui.badge></div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (["Father's name" => $c->conductor_father_name ?: '—', 'Age' => $c->conductor_age ?: '—', 'Gender' => $c->gender ?: '—',
                        'Mobile' => $c->conductor_mobile_number ?: '—', 'Address' => $c->conductor_address ?: '—', 'Added' => $day($c->added_date)] as $label => $value)
                        <div><dt class="text-ink-subtle">{{ $label }}</dt><dd class="text-ink">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card title="Documents" icon="file-text">
                <ul class="grid gap-2 text-sm sm:grid-cols-2">
                    @foreach ($docs as $column => $doc)
                        <li class="flex items-center justify-between gap-2 rounded-md border border-line px-3 py-2">
                            <span class="text-ink">{{ $doc['label'] }}</span>
                            @if ($doc['stored'])
                                <a href="{{ route('conductor.document', [$c->conductor_id, $column]) }}" target="_blank" class="font-medium text-primary-700 hover:underline dark:text-primary-300">Open</a>
                            @else
                                <span class="text-xs text-ink-subtle">Not uploaded</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>

            @include('partials.record-changes', ['changes' => $changes])

            @if ($request)
                @php($state = $requestStale ? ['No longer applies: discontinued again', 'neutral'] : ([0 => ['Pending approval', 'warning'], 1 => ['Applied', 'success'], 2 => ['Cancelled', 'neutral']][(int) $request->status] ?? ['Unknown', 'neutral']))
                <x-ui.card title="Continue request" icon="arrow-right">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <x-ui.badge :tone="$state[1]" dot>{{ $state[0] }}</x-ui.badge>
                        @if ((int) $request->status === 2 && $request->status_remarks)<span class="text-xs text-ink-subtle">{{ $request->status_remarks }}</span>@endif
                    </div>
                    <dl class="grid gap-2 text-sm">
                        @foreach ($requestLines as $label => $value)
                            <div class="grid gap-1 sm:grid-cols-[12rem_1fr]"><dt class="text-ink-subtle">{{ $label }}</dt><dd class="text-ink">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    @if ((int) $request->status === 0 && ! $requestStale)
                        <p class="mt-3 text-xs text-ink-subtle">The vehicle is assigned when the conductor is approved.</p>
                        @if ($raisedByMe)<p class="mt-2 text-xs text-ink-muted">You raised this request, so another person approves it.</p>@endif
                        @if ($isAdmin && ! $raisedByMe)
                            <div class="mt-3"><x-ui.button size="sm" variant="secondary" wire:click="confirmCancelRequest">Cancel continue request</x-ui.button></div>
                        @endif
                    @endif
                </x-ui.card>
            @endif
        </div>
        <x-slot:aside>
            <x-ui.card title="Vehicle" icon="bus">
                @if ($c->vehicle_id)
                    <p class="text-sm text-ink">On <strong>{{ $c->rc_number }}</strong>.</p>
                    @if ($canUnassign)
                        <div class="mt-3"><x-ui.button size="sm" variant="danger-outline" wire:click="confirmUnassign">Take off this vehicle</x-ui.button></div>
                    @endif
                @else
                    <p class="text-sm text-ink-muted">On no contract vehicle.</p>
                @endif
                @if ($prevVehicle || $prevConductor)
                    <p class="mt-3 text-xs text-ink-subtle">Added from the app to replace {{ $prevConductor ?? 'a conductor' }}{{ $prevVehicle ? ' on '.$prevVehicle : '' }}.</p>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.modal name="conductor-decision" :title="match ($pending) { 'approval' => $pendingApprove ? 'Approve this conductor?' : 'Take back the approval?', 'unassign' => 'Take him off the vehicle?', 'cancel-request' => 'Cancel the continue request?', default => 'Confirm' }" width="max-w-md">
        <p class="text-sm text-ink-muted">{{ match ($pending) {
            'approval' => $pendingApprove ? ($request && (int) $request->status === 0 ? 'His continue request is carried out: '.implode(' · ', array_intersect_key($requestLines, array_flip(['New', 'Replace']))).'.' : 'He can then be put on a vehicle.') : 'He stays active but can no longer be assigned.',
            'unassign' => 'The vehicle is freed and the change is logged, as in the old system.',
            'cancel-request' => 'He stays active and can be approved without the vehicle change.',
            default => '',
        } }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'conductor-decision')">Cancel</x-ui.button>
            <x-ui.button :variant="$pending === 'unassign' ? 'danger' : 'primary'" wire:click="decide" wire:loading.attr="disabled" wire:target="decide">Confirm</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
