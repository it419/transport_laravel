@php
    use App\Support\Name;
    use Illuminate\Support\Carbon;
@endphp
<div class="space-y-5">
    <x-ui.page-header banner icon="message" :breadcrumbs="['Office' => null, 'Notification Management' => route('managements.show', '18'), 'WhatsApp to a role' => null]"
                      title="WhatsApp to a role"
                      description="One WhatsApp text to every active, approved staff member of a role. Preview shows who gets it before anything is sent." />

    <x-ui.with-aside>
        <div class="space-y-5">
            <x-ui.card>
                <form wire:submit="preview" class="grid gap-6">
                    <x-ui.field label="Role" for="roleId" name="roleId" required>
                        <x-ui.select id="roleId" name="roleId" wire:model.live="roleId" placeholder="Select role" :options="$roles" />
                    </x-ui.field>
                    <x-ui.field label="Message" for="description" name="description" required hint="Plain text; emoji cannot be saved in the old system's table.">
                        <x-ui.textarea id="description" name="description" wire:model.live.debounce.400ms="description" rows="7" maxlength="2000" />
                    </x-ui.field>
                    <div class="flex justify-end gap-2 border-t border-line pt-4">
                        <x-ui.button type="submit" variant="secondary" icon="eye" wire:loading.attr="disabled" wire:target="preview">Preview recipients</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($recipients !== null)
                @php($count = $recipients['to']->count())
                <x-ui.card :title="'This goes to '.$count.' active staff'" icon="users" :meta="$roleName">
                    @if ($count === 0)
                        <x-ui.alert tone="warning">Nobody in this role has a usable mobile number, so there is no one to send to.</x-ui.alert>
                    @else
                        <ul class="grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($recipients['to'] as $s)
                                <li class="flex justify-between gap-2"><span class="truncate text-ink">{{ Name::display($s->name) }}</span><span class="tabular-nums text-ink-subtle">{{ $s->mobile_number }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($recipients['missing']->isNotEmpty())
                        <div class="mt-4 border-t border-line pt-3">
                            <p class="text-sm font-medium text-ink">Left out: no usable mobile number ({{ $recipients['missing']->count() }})</p>
                            <p class="mt-1 text-sm text-ink-muted">{{ $recipients['missing']->map(fn ($s) => Name::display($s->name).($s->mobile_number ? ' ('.$s->mobile_number.')' : ''))->implode(', ') }}</p>
                        </div>
                    @endif
                    @if ($count > 0)
                        <x-slot:footer>
                            <div class="flex items-center justify-between gap-3">
                                <span>Sent as one WhatsApp message, as in the old system.</span>
                                <x-ui.button icon="message" wire:click="send" wire:loading.attr="disabled" wire:target="send">Send to {{ $count }} {{ $count === 1 ? 'number' : 'numbers' }}</x-ui.button>
                            </div>
                        </x-slot:footer>
                    @endif
                </x-ui.card>
            @endif
        </div>
        <x-slot:aside>
            <x-ui.card title="Recently sent" icon="message" flush>
                @forelse ($recent as $r)
                    <div class="border-b border-line px-4 py-3 last:border-b-0">
                        <p class="line-clamp-2 text-sm text-ink">{{ $r->description }}</p>
                        <p class="mt-1 text-xs text-ink-subtle">{{ $r->role_name ?: '—' }} · {{ $r->added_date > '1000-01-01' ? Carbon::parse($r->added_date)->format('d M Y, H:i') : '—' }}</p>
                    </div>
                @empty
                    <p class="px-4 py-3 text-sm text-ink-muted">No role messages sent yet.</p>
                @endforelse
            </x-ui.card>
            <x-ui.card title="Who is included" icon="info">
                <p class="text-sm text-ink-muted">Active, approved staff of the role whose mobile number is a 10-digit Indian number. Others are listed in the preview so their numbers can be corrected.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
