<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Software Management' => route('managements.show', '46'), 'Roles' => null]" title="Roles"
                      description="Active roles, newest first. A role's permissions are set on its menu permissions; its slug never changes after it is created.">
        @if ($canAdd)
            <x-ui.button icon="users" :href="route('software.roles.create')">Add role</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search roles…" wire:model.live.debounce.300ms="search" aria-label="Search roles" /></div>
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col" class="w-12">#</th>
                <th scope="col">Role</th>
                <th scope="col">Slug</th>
                <th scope="col" class="num">Active staff</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="role-{{ $row->id }}">
                    <td class="tabular-nums text-ink-subtle">{{ $rows->firstItem() + $loop->index }}</td>
                    <td class="font-medium">{{ $row->role_name }}</td>
                    <td><code class="rounded bg-surface-muted px-1.5 py-0.5 text-xs text-ink-muted">{{ $row->slug }}</code></td>
                    <td class="num">{{ number_format((int) $row->staff_count) }}</td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ \Illuminate\Support\Carbon::parse($row->added_date)->format('d-m-Y') }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        @if ($canEdit)
                            <x-ui.button variant="ghost" size="sm" icon="wrench" :href="route('software.roles.edit', $row->id)">Edit</x-ui.button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="users" title="No roles found">{{ $search !== '' ? 'Try another search.' : 'Added roles appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>
</div>
