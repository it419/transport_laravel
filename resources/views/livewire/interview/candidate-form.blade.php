@php($reference = \App\Services\Interview\InterviewLists::PLATFORM_REFERENCE)
<div class="space-y-5">
    <x-ui.page-header banner icon="users" :breadcrumbs="['People' => null, 'Interview Management' => route('interview.index'), ($candidateId ? 'Edit' : 'Add') => null]"
                      :title="$candidateId ? 'Edit candidate' : 'Add candidate'"
                      description="Record a candidate after the interview. Approve or unapprove them from the list later." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-4 md:grid-cols-2">
                <x-ui.field label="Role" for="role_id" name="role_id" required>
                    <x-ui.select id="role_id" name="role_id" wire:model="role_id" placeholder="Select role" :options="$roles" />
                </x-ui.field>
                <x-ui.field label="Name" for="name" name="name" required>
                    <x-ui.input id="name" name="name" wire:model="name" maxlength="111" autocomplete="off" />
                </x-ui.field>
                <x-ui.field label="Mobile number" for="mobile_no" name="mobile_no" required hint="10 to 12 digits">
                    <x-ui.input id="mobile_no" name="mobile_no" wire:model.live.debounce.400ms="mobile_no" inputmode="numeric" maxlength="12" />
                </x-ui.field>
                <x-ui.field label="Qualification" for="qualification" name="qualification"><x-ui.input id="qualification" name="qualification" wire:model="qualification" maxlength="55" /></x-ui.field>
                <x-ui.field label="Experience" for="experience" name="experience"><x-ui.input id="experience" name="experience" wire:model="experience" maxlength="25" /></x-ui.field>
                <x-ui.field label="Previous salary" for="prev_salary" name="prev_salary"><x-ui.input id="prev_salary" name="prev_salary" wire:model="prev_salary" maxlength="11" /></x-ui.field>
                <x-ui.field label="Previous employer" for="prev_emp" name="prev_emp"><x-ui.input id="prev_emp" name="prev_emp" wire:model="prev_emp" maxlength="111" /></x-ui.field>
                <x-ui.field label="Where did the candidate find about us" for="int_info" name="int_info" required>
                    <x-ui.select id="int_info" name="int_info" wire:model="int_info" placeholder="Select platform" :options="\App\Services\Interview\InterviewLists::PLATFORMS" />
                </x-ui.field>
                <x-ui.field label="Reference info" for="reference" name="reference" required x-data x-show="$wire.int_info == {{ $reference }}" x-cloak>
                    <x-ui.input id="reference" name="reference" wire:model="reference" maxlength="111" />
                </x-ui.field>
                <div class="flex justify-end gap-2 md:col-span-2">
                    <x-ui.button variant="secondary" :href="route('interview.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $candidateId ? 'Save changes' : 'Save candidate' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Already on record?" icon="phone">
                @if ($sameMobile === null)
                    <p class="text-sm text-ink-subtle">Type a mobile number to check whether this candidate has been interviewed before.</p>
                @elseif ($sameMobile === [])
                    <p class="flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-300"><x-ui.icon name="check-circle" class="h-4 w-4" />No candidate with this number yet.</p>
                @else
                    <x-ui.alert tone="warning">Already on record: {{ count($sameMobile) === 1 ? 'one candidate has' : count($sameMobile).' candidates have' }} this mobile number.</x-ui.alert>
                    <ul class="mt-3 divide-y divide-line rounded-lg border border-line">
                        @foreach ($sameMobile as $match)
                            <li class="px-3 py-2 text-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="truncate font-medium text-ink">{{ \App\Support\Name::display($match->name) }}</span>
                                    @if ((int) $match->int_approval_status === 1)
                                        <x-ui.badge tone="success" dot>Approved</x-ui.badge>
                                    @else
                                        <x-ui.badge tone="neutral" dot>Not approved</x-ui.badge>
                                    @endif
                                </div>
                                <p class="text-xs text-ink-subtle">{{ $match->role_name ?: '—' }} · <span class="tabular-nums">{{ \Illuminate\Support\Carbon::parse($match->added_date)->format('d-m-Y') }}</span></p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            <x-ui.card title="Recent interviews" icon="users">
                <div class="flex items-baseline justify-between gap-3">
                    <p class="text-sm text-ink"><span class="text-2xl font-semibold tabular-nums">{{ $summary['month'] }}</span> {{ $summary['month'] === 1 ? 'candidate' : 'candidates' }} this month</p>
                    <x-ui.badge tone="success" dot>{{ $summary['approved'] }} approved</x-ui.badge>
                </div>
                @if ($summary['latest'] !== [])
                    <ul class="mt-4 divide-y divide-line rounded-lg border border-line">
                        @foreach ($summary['latest'] as $latest)
                            <li class="px-3 py-2 text-sm">
                                <p class="truncate text-ink">{{ \App\Support\Name::display($latest->name) }}</p>
                                <p class="text-xs text-ink-subtle">{{ $latest->role_name ?: '—' }} · <span class="tabular-nums">{{ \Illuminate\Support\Carbon::parse($latest->added_date)->format('d-m-Y') }}</span></p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
