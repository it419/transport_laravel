<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Software Management' => route('managements.show', '46'), 'Academy devices' => null]" title="Academy devices"
                      description="Attendance takes a staff member's in and out time from the punches on these devices only, for each academy they are assigned to. With no devices set here, devices whose name matches the academy's old device name are used (shown in grey)." />

    @unless ($hasCodeColumn)
        <x-ui.alert tone="danger">The academy_code column does not exist on this database yet, so devices cannot be set here. Run the old system's academy_code_migration.sql first. Until then attendance matches devices by each academy's device name.</x-ui.alert>
    @endunless
    @if ($unreadable)
        <x-ui.alert tone="warning">Could not read the device list from the biometric database. Academies show no devices until it can be read; nothing can be saved meanwhile.</x-ui.alert>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        <x-ui.stat label="Active academies" :value="number_format($total)" icon="building" />
        <x-ui.stat label="Devices set here" :value="number_format($counts['code'])" icon="check-circle" :href="route('software.devices', ['show' => 'code'])" />
        <x-ui.stat label="From device name only" :value="number_format($counts['name'])" icon="info" :href="route('software.devices', ['show' => 'name'])" />
        <x-ui.stat label="No device" :value="number_format($counts['none'])" icon="alert-triangle" :href="route('software.devices', ['show' => 'none'])" />
        <x-ui.stat label="Devices in the biometric database" :value="number_format(count($deviceList))" icon="zap" />
    </div>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search academies…" wire:model.live.debounce.300ms="search" aria-label="Search academies" /></div>
            <x-ui.select class="w-full sm:w-56" wire:model.live="show" aria-label="Show" :options="['code' => 'Devices set here', 'name' => 'From device name only', 'none' => 'No device', 'multi' => 'More than one device']" placeholder="All academies" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Academy</th>
                <th scope="col">Type</th>
                <th scope="col">Device name (old)</th>
                <th scope="col">Devices</th>
                @if ($canEdit)<th scope="col"><span class="sr-only">Actions</span></th>@endif
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="acdev-{{ $row['id'] }}">
                    <td class="tabular-nums text-ink-subtle">{{ $loop->iteration }}</td>
                    <td class="font-medium">{{ $row['name'] }}</td>
                    <td class="text-ink-muted">{{ $row['type'] ?: '—' }}</td>
                    <td class="text-ink-muted">{{ $row['device_name'] ?: '—' }}</td>
                    <td>
                        @if ($row['ids'] === [])
                            <span class="inline-flex items-center gap-1 text-xs text-red-700 dark:text-red-300"><x-ui.icon name="alert-triangle" class="h-3.5 w-3.5" />No device: no punches will show</span>
                        @else
                            <div class="flex flex-wrap gap-1">
                                @foreach ($row['ids'] as $deviceId)
                                    @php($device = $deviceList[$deviceId] ?? null)
                                    <span @class([
                                        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs',
                                        'bg-sky-100 text-sky-800 ring-1 ring-sky-200 dark:bg-sky-500/15 dark:text-sky-200 dark:ring-sky-500/30' => $row['source'] === 'code',
                                        'bg-surface-muted text-ink-muted ring-1 ring-dashed ring-line-strong' => $row['source'] === 'name',
                                    ]) @if ($device?->LastLogDownloadDate) title="Last log download: {{ $device->LastLogDownloadDate }}" @endif>
                                        {{ $devices->label($deviceId) }} <span class="opacity-70">#{{ $deviceId }}</span>
                                    </span>
                                @endforeach
                            </div>
                            @if ($row['source'] === 'name')
                                <p class="mt-1 text-[11px] text-ink-subtle">matched by device name, not set here</p>
                            @endif
                        @endif
                    </td>
                    @if ($canEdit)
                        <td class="w-px whitespace-nowrap text-right">
                            <x-ui.button variant="ghost" size="sm" icon="wrench" wire:click="edit({{ $row['id'] }})" :disabled="$unreadable || ! $hasCodeColumn">Edit</x-ui.button>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canEdit ? 6 : 5 }}"><x-ui.empty-state icon="building" title="No academies found">Try another search or filter.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    @if ($canEdit)
        <x-ui.modal name="academy-devices" :title="'Devices for '.($editingAcademy['name'] ?? 'academy')" width="max-w-xl"
                    description="Leave all unticked to go back to matching by the academy's old device name.">
            <div x-data="{ q: '' }" class="space-y-3">
                <x-ui.input icon="search" type="search" placeholder="Search devices by name or ID…" x-model="q" aria-label="Search devices" />
                <div class="max-h-72 space-y-0.5 overflow-y-auto rounded-lg border border-line p-1">
                    @foreach ($deviceList as $id => $device)
                        @php($label = $devices->label($id))
                        <label wire:key="dev-{{ $id }}" x-show="q === '' || @js(mb_strtolower($label.' '.$device->DeviceSName.' '.$id)).includes(q.toLowerCase())"
                               class="flex cursor-pointer items-center gap-3 rounded-md px-2 py-1.5 text-sm hover:bg-surface-muted">
                            <input type="checkbox" value="{{ $id }}" wire:model.live="selected" class="h-4 w-4 rounded border-line-strong text-primary-600">
                            <span class="flex-1 text-ink">{{ $label }} <span class="text-ink-subtle">#{{ $id }}</span></span>
                            @if ($device->DeviceSName && $device->DeviceSName !== $device->DeviceFName)
                                <span class="text-xs text-ink-subtle">{{ $device->DeviceSName }}</span>
                            @endif
                        </label>
                    @endforeach
                    @foreach ($unknownDevices as $id)
                        <label wire:key="dev-unknown-{{ $id }}" class="flex cursor-pointer items-center gap-3 rounded-md px-2 py-1.5 text-sm hover:bg-surface-muted">
                            <input type="checkbox" value="{{ $id }}" wire:model.live="selected" class="h-4 w-4 rounded border-line-strong text-primary-600">
                            <span class="flex-1 text-ink">Unknown device <span class="text-ink-subtle">#{{ $id }}</span></span>
                            <span class="text-xs text-red-700 dark:text-red-300">no longer in the biometric database: untick it</span>
                        </label>
                    @endforeach
                </div>
                @error('selected')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
                @foreach ($shared as $device => $others)
                    <p class="flex items-start gap-2 text-xs text-amber-700 dark:text-amber-300"><x-ui.icon name="alert-triangle" class="mt-0.5 h-3.5 w-3.5 shrink-0" /><span><strong>{{ $device }}</strong> is also used by {{ implode(', ', $others) }}.</span></p>
                @endforeach
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'academy-devices')">Cancel</x-ui.button>
                <x-ui.button wire:click="save" wire:loading.attr="disabled" wire:target="save">Save devices</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
