@php($Q = \App\Queries\Driver\DriverQuery::class)
@php($M = \App\Services\Driver\DriverMessages::class)
@php($approved = (int) $d->driver_approval_status === 1)
@php($active = (int) $d->status === 1 && (int) $d->is_deleted !== 1)
@php($day = fn ($v) => $v && ! str_starts_with((string) $v, '0000') ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : '—')
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Driver Management' => route('managements.show', '1'), ($active ? 'Drivers' : 'Discontinued') => route($active ? 'driver.index' : 'driver.discontinued'), ($d->name ?: 'Driver') => null]"
                      :title="$d->name ?: 'Driver'"
                      :description="($d->academy ?? 'NA').' · '.($d->zone ?? 'NA').' · Licence '.($d->license_number ?: '—')">
        @if ($canApprove)
            @if ($approved)
                <x-ui.button variant="secondary" wire:click="confirmApproval(false)">Unapprove</x-ui.button>
            @else
                <x-ui.button icon="check" wire:click="confirmApproval(true)">Approve</x-ui.button>
            @endif
        @endif
        @if ($canContinue)
            <x-ui.button icon="arrow-right" :href="route('driver.continue', $d->driver_id)">Continue</x-ui.button>
        @endif
        @if ($canFetch)
            <x-ui.button variant="secondary" icon="search" wire:click="fetchLicence" wire:loading.attr="disabled" wire:target="fetchLicence">Fetch licence</x-ui.button>
        @endif
        @if ($canEdit)
            <x-ui.button variant="secondary" icon="wrench" :href="route('driver.edit', $d->driver_id)">Edit</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ((int) $d->is_deleted === 1)
        <x-ui.alert tone="danger">Deleted: {{ $d->delete_remark ?: 'no remark' }}.</x-ui.alert>
    @elseif ((int) $d->status !== 1)
        <x-ui.alert tone="warning">Discontinued on {{ $day($d->discontinue_date) }}: {{ $d->discontinue_reason ?: 'no reason recorded' }}.</x-ui.alert>
    @endif
    @if ($licenceState === 'expired')
        <x-ui.alert tone="danger">The transport licence ran out on {{ $day($d->transport_doe) }}.</x-ui.alert>
    @elseif ($licenceState === 'soon')
        <x-ui.alert tone="warning">The transport licence runs out on {{ $day($d->transport_doe) }}, within {{ $Q::SOON_DAYS }} days.</x-ui.alert>
    @endif

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card title="Licence record" icon="shield-check">
                <div class="mb-4 flex flex-wrap items-start gap-4">
                    @if ($hasPhoto)
                        <img src="{{ route('driver.photo', $d->driver_id) }}" alt="Photo of {{ $d->name }}" class="h-24 w-24 rounded-md border border-line object-cover" loading="lazy">
                    @endif
                    <x-ui.badge :tone="$approved ? 'success' : 'warning'" dot>{{ $Q::approvalLabel($d->driver_approval_status) }}</x-ui.badge>
                </div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (["Father's / husband's name" => $d->father_or_husband_name ?: '—', 'Date of birth' => $d->dob ?: '—', 'Gender' => $d->gender ?: '—',
                        'Transport valid to' => $d->transport_doe ?: '—', 'Licence valid to' => $d->doe ?: '—', 'Vehicle classes' => $d->vehicle_classes ?: '—',
                        'Mobile' => $d->contact_number ?: '—', 'Aadhaar' => $d->adhaar_number ?: '—', 'Blood group' => $d->blood_group ?: '—',
                        'Address' => $d->permanent_address ?: '—', 'State' => $d->state ?: '—', 'Added' => $day($d->added_date)] as $label => $value)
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
                                <a href="{{ route('driver.document', [$d->driver_id, $column]) }}" target="_blank" class="font-medium text-primary-700 hover:underline dark:text-primary-300">Open</a>
                            @else
                                <span class="text-xs text-ink-subtle">Not uploaded</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>

            @if ($messages !== [])
                <x-ui.card title="Messages to the principal" icon="message">
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($messages as $m)
                            @php($tone = [$M::WAITING => ['Waiting', 'warning'], $M::SENDING => ['Sending', 'primary'], $M::SENT => ['Sent', 'success'], $M::FAILED => ['Failed', 'danger']][(int) $m->status] ?? ['Unknown', 'neutral'])
                            <li wire:key="message-{{ $m->id }}" class="flex flex-wrap items-center gap-3 py-2">
                                <x-ui.badge :tone="$tone[1]" dot>{{ $tone[0] }}</x-ui.badge>
                                <span class="text-ink">Assigned to {{ $m->rc_number ?? 'a vehicle' }}</span>
                                <span class="text-xs tabular-nums text-ink-subtle">{{ \Illuminate\Support\Carbon::parse($m->created_at)->format('d-m-Y H:i') }}{{ $m->mobile ? ' · to '.$m->mobile : ' · no principal number' }}</span>
                                @if ($m->note)<span class="text-xs text-ink-muted">{{ $m->note }}</span>@endif
                                @if ($canResend && in_array((int) $m->status, [$M::WAITING, $M::FAILED], true))
                                    <x-ui.button class="ml-auto" size="sm" variant="secondary" wire:click="resend({{ $m->id }})" wire:loading.attr="disabled" wire:target="resend">{{ (int) $m->status === $M::WAITING ? 'Send now' : 'Send again' }}</x-ui.button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif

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
                        <p class="mt-3 text-xs text-ink-subtle">The vehicle is assigned when the driver is approved.</p>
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
                @if ($d->vehicle_id)
                    <p class="text-sm text-ink">On <strong>{{ $d->rc_number }}</strong>.</p>
                    @if ($canUnassign)
                        <div class="mt-3"><x-ui.button size="sm" variant="danger-outline" wire:click="confirmUnassign">Take off this vehicle</x-ui.button></div>
                    @endif
                @else
                    <p class="text-sm text-ink-muted">On no contract vehicle.</p>
                @endif
                @if ($prevVehicle || $prevDriver)
                    <p class="mt-3 text-xs text-ink-subtle">Added from the app to replace {{ $prevDriver ?? 'a driver' }}{{ $prevVehicle ? ' on '.$prevVehicle : '' }}.</p>
                @endif
            </x-ui.card>
            <x-ui.card title="Continued" icon="clipboard">
                <p class="text-sm text-ink-muted">{{ (int) $d->continue_count === 0 ? 'Never continued.' : 'Continued '.(int) $d->continue_count.' '.((int) $d->continue_count === 1 ? 'time' : 'times').'.' }}</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>

    <x-ui.modal name="driver-decision" :title="match ($pending) { 'approval' => $pendingApprove ? 'Approve this driver?' : 'Take back the approval?', 'unassign' => 'Take him off the vehicle?', 'cancel-request' => 'Cancel the continue request?', default => 'Confirm' }" width="max-w-md">
        <p class="text-sm text-ink-muted">{{ match ($pending) {
            'approval' => $pendingApprove ? ($request && (int) $request->status === 0 ? 'His continue request is carried out: '.implode(' · ', array_intersect_key($requestLines, array_flip(['New', 'Replace']))).'.' : 'He can then be put on a vehicle.') : 'He stays active but can no longer be assigned.',
            'unassign' => 'The vehicle is freed and the change is logged, as in the old system.',
            'cancel-request' => 'He stays active and can be approved without the vehicle change.',
            default => '',
        } }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'driver-decision')">Cancel</x-ui.button>
            <x-ui.button :variant="$pending === 'unassign' ? 'danger' : 'primary'" wire:click="decide" wire:loading.attr="disabled" wire:target="decide">Confirm</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
