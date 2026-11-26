@php
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header :breadcrumbs="['Office' => null, 'Notification Management' => route('managements.show', '18'), 'Notifications' => null]"
                      title="Notifications"
                      description="Notices shown to every staff member of a role on their dashboard, and how many have seen each.">
        @if ($canAdd)
            <x-ui.button icon="bell" :href="route('notification.create')">Add notification</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.select class="w-full sm:w-56" wire:model.live="role" placeholder="Every role" :options="$roles" aria-label="Role" />
            <x-ui.input icon="search" type="search" class="w-full sm:w-72" wire:model.live.debounce.300ms="search" placeholder="Search the text…" aria-label="Search the text" />
            <span wire:loading class="ml-auto text-xs text-ink-subtle">Updating…</span>
        </x-slot:toolbar>
        <thead>
            <tr>
                <th scope="col">Role</th>
                <th scope="col">Notice</th>
                <th scope="col">Seen</th>
                <th scope="col">Status</th>
                <th scope="col">Added</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                @php($active = (int) $row->status === 1)
                @php($seen = (int) $row->seen_count)
                @php($of = (int) $row->audience_count)
                <tr wire:key="notification-{{ $row->notification_id }}">
                    <td class="whitespace-nowrap font-medium">{{ $row->role_name ?: '—' }}</td>
                    <td class="max-w-md">
                        <p class="line-clamp-3 whitespace-pre-line text-ink-muted">{{ $row->description }}</p>
                        @if (trim((string) $row->notification_document) !== '')
                            <a href="{{ route('notification.document', $row->notification_id) }}" target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1 text-xs font-medium text-primary-700 hover:underline dark:text-primary-300">
                                <x-ui.icon name="file-text" class="h-3.5 w-3.5" />Document
                            </a>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">
                        <div class="flex items-center gap-2">
                            <span class="h-1.5 w-16 overflow-hidden rounded-full bg-surface-muted ring-1 ring-line" aria-hidden="true">
                                <span class="block h-full rounded-full bg-emerald-500" style="width: {{ $of > 0 ? min(100, round($seen / $of * 100)) : 0 }}%"></span>
                            </span>
                            @if ($canSeen)
                                <a href="{{ route('notification.seen', $row->notification_id) }}" class="text-sm text-primary-700 hover:underline dark:text-primary-300">Seen by {{ $seen }} of {{ $of }}</a>
                            @else
                                <span class="text-sm text-ink-muted">Seen by {{ $seen }} of {{ $of }}</span>
                            @endif
                        </div>
                    </td>
                    <td class="whitespace-nowrap">
                        @if ($canToggle)
                            <button type="button" wire:click="confirmToggle({{ $row->notification_id }})" class="rounded-md" title="{{ $active ? 'Switch off' : 'Switch on' }}">
                                <x-ui.badge :tone="$active ? 'success' : 'neutral'" dot>{{ $active ? 'Active' : 'Off' }}</x-ui.badge>
                            </button>
                        @else
                            <x-ui.badge :tone="$active ? 'success' : 'neutral'" dot>{{ $active ? 'Active' : 'Off' }}</x-ui.badge>
                        @endif
                    </td>
                    <td class="whitespace-nowrap tabular-nums text-ink-muted">{{ $row->added_date > '1000-01-01' ? Carbon::parse($row->added_date)->format('d-m-Y') : '—' }}</td>
                    <td class="w-px whitespace-nowrap text-right">
                        <div class="flex justify-end gap-1">
                            @if ($canEdit)
                                <x-ui.button size="sm" variant="secondary" :href="route('notification.edit', $row->notification_id)">Edit</x-ui.button>
                            @endif
                            @if ($canDelete)
                                <x-ui.button size="sm" variant="danger-outline" wire:click="confirmDelete({{ $row->notification_id }})">Delete</x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="bell" title="No notices found">{{ $filtered ? 'Try another role or word.' : 'Notices you add appear here.' }}</x-ui.empty-state></td></tr>
            @endforelse
        </tbody>
        <x-slot:footer><x-ui.pagination :paginator="$rows" /></x-slot:footer>
    </x-ui.table>

    @if ($canToggle)
        @php($on = $pending && (int) $pending->status === 1)
        <x-ui.confirm name="notification-toggle" :title="$on ? 'Switch this notice off?' : 'Switch this notice on?'" :confirm="$on ? 'Switch off' : 'Switch on'" :tone="$on ? 'danger' : 'primary'" wire:click="toggle">
            @if ($pending)
                {{ $on ? 'Staff of the role ('.$pending->role_name.') will no longer see it on their dashboard.' : 'Staff of the role ('.$pending->role_name.') will see it on their dashboard again.' }}
            @endif
        </x-ui.confirm>
    @endif
    @if ($canDelete)
        <x-ui.confirm name="notification-delete" title="Delete this notice?" confirm="Delete" tone="danger" wire:click="delete">
            @if ($pending)
                The notice to <strong class="text-ink">{{ $pending->role_name }}</strong> is removed for good, as in the old system. To hide it for now, switch it off instead.
            @endif
        </x-ui.confirm>
    @endif
</div>
