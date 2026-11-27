<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Billing' => null, 'Vendor Management' => route('managements.show', '7'), 'Discontinued vendors' => null]"
                      title="Discontinued vendors"
                      description="Vendors that were discontinued, with the reason given. Continuing one puts it back on the vendor list, to be approved again." />

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-52" wire:model.live="academy" placeholder="Every academy" :options="$academies" aria-label="Academy" />
            <x-ui.input class="w-full sm:w-56" type="search" wire:model.live.debounce.400ms="keyword" placeholder="Name, code, mobile, PAN…" aria-label="Search vendors" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Vendor</th>
                <th scope="col">Academy</th>
                <th scope="col">Code</th>
                <th scope="col">PAN</th>
                <th scope="col">Mobile</th>
                <th scope="col">Reason</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="dv-{{ $row->vendor_id }}">
                    <td class="font-medium text-ink">{{ $row->vendor_name }}</td>
                    <td>{{ $names['academies'][(int) $row->academy_id] ?? 'NA' }}<div class="text-xs text-ink-subtle">{{ $names['zones'][(int) $row->zone_id] ?? 'NA' }}</div></td>
                    <td class="whitespace-nowrap tabular-nums">{{ $row->vendor_code }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $row->pan_no }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $row->mobile_no }}</td>
                    <td class="max-w-xs text-ink-muted">{{ $row->discontinue_remarks ?: '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <div class="flex justify-end gap-1">
                            @if ($canView)
                                <x-ui.button size="sm" variant="secondary" :href="route('vendor.show', $row->vendor_id)">View</x-ui.button>
                            @endif
                            @if ($canContinue)
                                <x-ui.button size="sm" wire:click="confirmContinue({{ $row->vendor_id }})">Continue</x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="user" title="No discontinued vendors">Vendors that are discontinued appear here.</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canContinue)
        <x-ui.confirm name="vendor-continue" title="Continue this vendor?" confirm="Continue" tone="primary" wire:click="continueVendor">
            @if ($pending)
                <strong class="text-ink">{{ $pending->vendor_name }}</strong> goes back on the vendor list as not approved; approve it there before giving it vehicles.
            @endif
        </x-ui.confirm>
    @endif
</div>
