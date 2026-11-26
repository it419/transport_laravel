<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['People' => null, 'Strike & Settlement' => null]" title="Strikes and settlements"
                      description="Strikes and stoppages by zone and academy, and how each one was settled.">
        @if ($canManage)
            <x-ui.button icon="alert-triangle" :href="route('strike.create')">Record a strike</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-44" wire:model.live="zoneId" placeholder="All zones" :options="$zones" aria-label="Zone" />
            <x-ui.select class="w-full sm:w-52" wire:model.live="academyId" :placeholder="$zoneId ? 'All academies' : 'Choose a zone first'" :options="$academies" aria-label="Academy" :disabled="! $zoneId" />
            <x-ui.select class="w-full sm:w-40" wire:model.live="status" placeholder="Any status" :options="['pending' => 'Pending', 'resolved' => 'Resolved']" aria-label="Status" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Zone</th>
                <th scope="col">Academy</th>
                <th scope="col">Date</th>
                <th scope="col">Description</th>
                <th scope="col">Status</th>
                <th scope="col">Documents</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php
                    $pending = (int) $row->resolved_status === 0;
                    $days = $pending ? (int) \Illuminate\Support\Carbon::parse($row->incident_date)->startOfDay()->diffInDays($today, false) : null;
                @endphp
                <tr wire:key="strike-{{ $row->settlement_id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="text-ink-muted">{{ $row->zone_name ?: '-' }}</td>
                    <td class="font-medium">{{ $row->academy_name ?: '-' }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->incident_date)->format('d-M-Y') }}</td>
                    <td class="max-w-xs"><p class="line-clamp-2 text-ink-muted">{{ $row->description }}</p></td>
                    <td class="whitespace-nowrap">
                        @if ($pending)
                            <x-ui.badge tone="warning" dot>Pending</x-ui.badge>
                            {{-- S8: days since the incident date; highlighted from 7 days, red from 30 --}}
                            <div @class(['mt-1 text-xs tabular-nums', 'text-ink-subtle' => $days < 7, 'font-medium text-amber-700 dark:text-amber-300' => $days >= 7 && $days < 30, 'font-medium text-red-700 dark:text-red-300' => $days >= 30])
                                 title="Days since the incident date">{{ $days < 0 ? 'Future date' : 'Open '.$days.' '.($days === 1 ? 'day' : 'days') }}</div>
                        @else
                            <x-ui.badge tone="success" dot>Resolved</x-ui.badge>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-sm">
                        @if ($row->document)
                            <a href="{{ route('strike.document', [$row->settlement_id, 'document']) }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline dark:text-primary-300">Notice</a>
                        @endif
                        @if ($row->settlement_document)
                            @if ($row->document)<span class="text-ink-subtle">·</span>@endif
                            <a href="{{ route('strike.document', [$row->settlement_id, 'settlement-document']) }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline dark:text-primary-300">Settlement</a>
                        @endif
                        @if (! $row->document && ! $row->settlement_document)<span class="text-ink-subtle">—</span>@endif
                    </td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($pending && $canManage)
                            <x-ui.button size="sm" variant="secondary" wire:click="confirmResolve({{ $row->settlement_id }})">Mark resolved</x-ui.button>
                        @endif
                        <x-ui.dropdown>
                            <x-ui.dropdown-item icon="eye" :href="route('strike.show', $row->settlement_id)">View</x-ui.dropdown-item>
                            @if ($pending && $canManage)
                                <x-ui.dropdown-item icon="wrench" :href="route('strike.edit', $row->settlement_id)">Edit</x-ui.dropdown-item>
                            @endif
                        </x-ui.dropdown>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="check-circle" title="No strikes found">{{ $zoneId || $status !== '' ? 'Try another filter.' : 'Recorded strikes appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canManage)
        <x-ui.modal name="resolve-strike" title="Mark strike resolved" description="Record how it was settled. Resolved strikes can no longer be edited.">
            <div class="grid gap-4">
                <x-ui.field label="Settlement remarks" for="resolve-remarks" name="resolveRemarks" required>
                    <x-ui.textarea id="resolve-remarks" name="resolveRemarks" wire:model="resolveRemarks" rows="4" />
                </x-ui.field>
                <x-ui.field label="Settlement document" for="settlement-document" name="settlementDocument" required>
                    <x-ui.file-drop id="settlement-document" model="settlementDocument" :hint="'PDF, JPG, PNG, Word or Excel, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                </x-ui.field>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'resolve-strike')">Cancel</x-ui.button>
                <x-ui.button wire:click="saveResolve" wire:loading.attr="disabled" wire:target="saveResolve,settlementDocument">Mark resolved</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
