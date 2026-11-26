@php
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header banner icon="bell" :breadcrumbs="['Office' => null, 'Notification Management' => route('managements.show', '18'), 'Notifications' => route('notification.index'), ($notificationId ? 'Edit' : 'Add') => null]"
                      :title="$notificationId ? 'Edit notification' : 'Add notification'"
                      description="Every active staff member of the role sees the notice on their dashboard until it is switched off." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <x-ui.field label="Role" for="roleId" name="roleId" required>
                    <x-ui.select id="roleId" name="roleId" wire:model.live="roleId" placeholder="Select role" :options="$roles" />
                </x-ui.field>
                <x-ui.field label="Notice" for="description" name="description" required>
                    <x-ui.textarea id="description" name="description" wire:model="description" rows="7" maxlength="5000" />
                </x-ui.field>
                <x-ui.field label="Document" for="document" name="document">
                    <x-ui.file-drop id="document" model="document" accept=".pdf,.jpg,.jpeg,.png" :current="$currentDocument"
                                    :hint="($notificationId ? 'Optional: replaces the current document. ' : 'Optional. ').'JPG, PNG or PDF, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('notification.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">{{ $notificationId ? 'Save changes' : 'Add notification' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Who will see it" icon="users">
                @if ($roleName !== null)
                    <p class="text-2xl font-semibold tabular-nums text-ink">{{ number_format($audience) }}</p>
                    <p class="text-sm text-ink-muted">active, approved {{ $audience === 1 ? 'staff member' : 'staff members' }} with the role <strong class="text-ink">{{ $roleName }}</strong>. Each sees the newest notice of their role when they open the dashboard and presses OK once it is read.</p>
                @else
                    <p class="text-sm text-ink-muted">Choose a role to see how many staff will get the notice.</p>
                @endif
            </x-ui.card>
            @if ($roleName !== null)
                <x-ui.card title="This role's recent notices" icon="bell" flush>
                    @forelse ($recent as $r)
                        <div class="border-b border-line px-4 py-3 last:border-b-0">
                            <p class="line-clamp-2 text-sm text-ink">{{ $r->description }}</p>
                            <p class="mt-1 text-xs text-ink-subtle">{{ $r->added_date > '1000-01-01' ? Carbon::parse($r->added_date)->format('d M Y') : '—' }} · Seen by {{ (int) $r->seen_count }} of {{ (int) $r->audience_count }}{{ (int) $r->status === 1 ? '' : ' · off' }}</p>
                        </div>
                    @empty
                        <p class="px-4 py-3 text-sm text-ink-muted">No earlier notices to this role.</p>
                    @endforelse
                </x-ui.card>
            @endif
        </x-slot:aside>
    </x-ui.with-aside>
</div>
