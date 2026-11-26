<div class="space-y-5">
    <x-ui.page-header banner icon="clipboard" :breadcrumbs="['Office' => null, 'Task Management' => route('managements.show', '38'), 'Tasks' => route('task.index'), ($taskId ? 'Edit' : 'Add') => null]"
                      :title="$taskId ? 'Edit task' : 'Add task'"
                      :description="$taskId ? 'Staff you add get the task on WhatsApp; staff you take off lose their assignment.' : 'Each staff member gets the task and its file on WhatsApp.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                @unless ($byInspector)
                    <x-ui.field label="Assign to" for="roleId" name="roleId" required hint="The role whose staff get the task.">
                        <x-ui.select id="roleId" name="roleId" wire:model.live="roleId" placeholder="Select role" :options="$roles" />
                    </x-ui.field>
                @endunless

                <x-ui.field label="Staff" for="staff-search" name="staffIds" required>
                    @if ($staff === [])
                        <p class="rounded-md border border-dashed border-line px-3 py-4 text-sm text-ink-subtle">
                            {{ $byInspector ? 'No CTS staff found in your academies.' : ($roleId ? 'No active staff with an academy in this role.' : 'Choose who the task is for first.') }}
                        </p>
                    @else
                        <div x-data="{ q: '' }" class="rounded-md border border-line">
                            <div class="flex flex-wrap items-center gap-2 border-b border-line bg-surface-muted px-3 py-2">
                                <x-ui.input id="staff-search" type="search" x-model="q" placeholder="Find a name or academy…" class="w-full sm:w-64" aria-label="Find staff" />
                                <x-ui.button type="button" size="sm" variant="secondary" wire:click="selectAll">Select all</x-ui.button>
                                @if ($staffIds !== [])
                                    <x-ui.button type="button" size="sm" variant="ghost" wire:click="$set('staffIds', [])">Clear</x-ui.button>
                                @endif
                                <span class="ml-auto text-xs text-ink-subtle">{{ count($staffIds) }} of {{ count($staff) }} chosen</span>
                            </div>
                            <ul class="grid max-h-72 gap-x-4 overflow-y-auto p-2 sm:grid-cols-2 2xl:grid-cols-3">
                                @foreach ($staff as $id => $label)
                                    <li wire:key="staff-{{ $id }}" x-show="q === '' || @js(mb_strtolower($label)).includes(q.toLowerCase())">
                                        <label class="flex cursor-pointer items-start gap-2 rounded px-2 py-1.5 text-sm hover:bg-surface-muted">
                                            <input type="checkbox" value="{{ $id }}" wire:model.live="staffIds" class="mt-0.5 rounded border-line-strong text-primary-600 focus:ring-primary-500">
                                            <span>{{ $label }}</span>
                                        </label>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        @foreach ($errors->get('staffIds.*') as $messages)
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $messages[0] }}</p>
                            @break
                        @endforeach
                    @endif
                </x-ui.field>

                <x-ui.field label="Task detail" for="description" name="description" required>
                    <x-ui.textarea id="description" name="description" wire:model="description" rows="5" maxlength="5000" />
                </x-ui.field>

                <div class="grid gap-4 lg:grid-cols-2">
                    <x-ui.field label="Expiry date and time" for="expiry" name="expiry" :required="! ($taskId && $currentExpiry === '')"
                                :hint="$taskId && $currentExpiry === '' ? 'This task is open-ended (its 3rd and final assignment): leave empty to keep it open.' : 'After this the task shows as expired and can be reassigned.'">
                        <x-ui.input id="expiry" name="expiry" type="datetime-local" wire:model="expiry" />
                    </x-ui.field>
                    <x-ui.field label="Attachment" for="attachment" name="attachment" :required="! $taskId">
                        <x-ui.file-drop id="attachment" model="attachment" accept=".pdf,.jpg,.jpeg,.png,.gif" :current="$currentFile"
                                        :hint="($taskId ? 'Optional: replaces the current file. ' : '').'PDF, JPG, PNG or GIF, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                    </x-ui.field>
                </div>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$taskId ? route('task.show', $taskId) : route('task.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,attachment">{{ $taskId ? 'Save changes' : 'Add task' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Who can be chosen" icon="users">
                <p class="text-sm text-ink-muted">
                    @if ($byInspector)
                        Your CTS staff: active CTS and CTS store in-charges who share an academy with you. Your tasks carry no points, and you accept or reject them yourself.
                    @else
                        Active staff of the chosen role who have an academy, shown with their academies, as in the old system.
                    @endif
                </p>
            </x-ui.card>
            <x-ui.card title="Points" icon="star">
                <p class="text-sm text-ink-muted">Each assignment counts -100 until it is accepted (+100). A rejected task counts -50 on the points page.</p>
            </x-ui.card>
            <x-ui.card title="WhatsApp" icon="message">
                <p class="text-sm text-ink-muted">Worded as in the old system and sent in the background, two seconds apart, with the task's file. A CTS's inspector gets a copy. Each message is listed on the task, where a failed one can be sent again.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
