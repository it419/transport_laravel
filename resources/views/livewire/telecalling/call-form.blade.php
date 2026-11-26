<div class="space-y-5">
    <x-ui.page-header banner icon="phone" :breadcrumbs="['People' => null, 'Telecalling' => route('managements.show', '23'), 'Telecalling listing' => route('telecalling.index'), ($callId ? 'Edit' : 'Log a call') => null]"
                      :title="$callId ? 'Edit call' : 'Log a call'"
                      :description="$callId ? 'Correct the call or add remarks. No WhatsApp is sent for an edit.' : 'Log a call and forward it to a staff member. The caller, the staff member and the supervisor get it on WhatsApp.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <fieldset class="grid gap-4">
                    <legend class="mb-1 text-sm font-semibold text-ink">Caller</legend>
                    <div class="grid gap-4 lg:grid-cols-[1fr_14rem_1fr]">
                        <x-ui.field label="Caller name" for="callerName" name="callerName" required>
                            <x-ui.input id="callerName" name="callerName" wire:model="callerName" maxlength="121" />
                        </x-ui.field>
                        <x-ui.field label="Caller mobile" for="callerNo" name="callerNo" required>
                            <x-ui.input id="callerNo" name="callerNo" wire:model="callerNo" inputmode="numeric" maxlength="10" placeholder="10 digits" />
                        </x-ui.field>
                        <x-ui.field label="Call from" for="callFrom" name="callFrom" required>
                            <x-ui.select id="callFrom" name="callFrom" wire:model="callFrom" placeholder="Select" :options="\App\Queries\Telecalling\CallQuery::FROM" />
                        </x-ui.field>
                    </div>
                </fieldset>

                <fieldset class="grid gap-4 border-t border-line pt-5">
                    <legend class="mb-1 text-sm font-semibold text-ink">Call</legend>
                    <div class="grid gap-4 lg:grid-cols-3">
                        <x-ui.field label="Nature of call" for="callNature" name="callNature" required>
                            <x-ui.select id="callNature" name="callNature" wire:model="callNature" placeholder="Select" :options="\App\Queries\Telecalling\CallQuery::NATURE" />
                        </x-ui.field>
                        <x-ui.field label="Mode" for="callMode" name="callMode" required>
                            <x-ui.select id="callMode" name="callMode" wire:model="callMode" placeholder="Select" :options="\App\Queries\Telecalling\CallQuery::MODE" />
                        </x-ui.field>
                        <x-ui.field label="Academy" for="academyId" name="academyId" required>
                            <x-ui.select id="academyId" name="academyId" wire:model="academyId" placeholder="Select academy" :options="$academies" />
                        </x-ui.field>
                    </div>
                    <x-ui.field label="Description" for="description" name="description" required>
                        <x-ui.textarea id="description" name="description" wire:model="description" rows="4" maxlength="250" placeholder="What the caller said (up to 250 characters; it goes into the WhatsApp to the staff member)" />
                    </x-ui.field>
                </fieldset>

                <fieldset class="grid gap-4 border-t border-line pt-5">
                    <legend class="mb-1 text-sm font-semibold text-ink">Forward to</legend>
                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-ui.field label="Role" for="roleId" name="roleId" required>
                            <x-ui.select id="roleId" name="roleId" wire:model.live="roleId" placeholder="Select role" :options="$roles" />
                        </x-ui.field>
                        <x-ui.field label="Staff member" for="staffId" name="staffId" required>
                            <x-ui.select id="staffId" name="staffId" wire:model.live="staffId" :placeholder="$roleId ? 'Select staff member' : 'Choose a role first'" :options="$staff" :disabled="! $roleId" />
                        </x-ui.field>
                    </div>
                    @if ($callId)
                        <x-ui.field label="Remarks" for="remarks" name="remarks">
                            <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="3" maxlength="222" />
                        </x-ui.field>
                    @endif
                </fieldset>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$callId ? route('telecalling.show', $callId) : route('telecalling.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $callId ? 'Save changes' : 'Log call and send WhatsApp' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-slot:aside>
            <x-ui.card title="Staff member's open calls" icon="phone" info="Calls assigned to the chosen staff member that are not resolved yet.">
                @if ($assigneeOpen === null)
                    <p class="text-sm text-ink-subtle">Choose a role and a staff member to see how many calls they still have open.</p>
                @else
                    <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ $assigneeOpen }}</span> open {{ $assigneeOpen === 1 ? 'call' : 'calls' }} with {{ $staff[$staffId] }}</p>
                @endif
            </x-ui.card>

            @unless ($callId)
                <x-ui.card title="WhatsApp on saving" icon="message">
                    <ul class="space-y-2 text-sm text-ink-muted">
                        <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The caller: the ticket number and who has the call.</li>
                        <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The staff member: the caller, nature and description.</li>
                        @if ($supervisor)
                            <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The supervisor: a short copy.</li>
                        @else
                            <li class="flex gap-2"><x-ui.icon name="info" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />No supervisor copy: no number is set.</li>
                        @endif
                    </ul>
                    <p class="mt-3 border-t border-line pt-3 text-xs text-ink-subtle">A message that cannot be sent is shown on the call; the call is kept.</p>
                </x-ui.card>
            @endunless
        </x-slot:aside>
    </x-ui.with-aside>
</div>
