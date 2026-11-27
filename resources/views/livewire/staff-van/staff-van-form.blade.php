<div class="space-y-5">
    <x-ui.page-header banner icon="bus" :breadcrumbs="['People' => null, 'Staff in Van Management' => route('managements.show', '25'), 'Staff in Van' => route('staffvan.index'), ($entryId ? 'Edit' : 'Add') => null]"
                      :title="$entryId ? 'Edit staff in van' : 'Add staff in van'"
                      description="A school staff member who travels in a student van: who, which van, and where they get on." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-2">
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" :placeholder="$academies === [] ? 'No academy assigned' : 'Select academy'" :options="$academies" />
                    </x-ui.field>
                    <x-ui.field label="Staff type" for="staffType" name="staffType" required>
                        <x-ui.select id="staffType" name="staffType" wire:model="staffType" placeholder="Select staff type" :options="\App\Queries\StaffVan\StaffVanQuery::TYPES" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Employee ID" for="employeeId" name="employeeId" required>
                        <x-ui.input id="employeeId" name="employeeId" wire:model="employeeId" maxlength="100" autocomplete="off" />
                    </x-ui.field>
                    <x-ui.field label="Staff name" for="empName" name="empName" required class="lg:col-span-2">
                        <x-ui.input id="empName" name="empName" wire:model="empName" maxlength="200" autocomplete="off" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-2">
                    <x-ui.field label="Vehicle" for="vehicleId" name="vehicleId" required>
                        <x-ui.select id="vehicleId" name="vehicleId" wire:model="vehicleId" placeholder="Select vehicle" :options="$vehicles" />
                    </x-ui.field>
                    <x-ui.field label="Stoppage" for="stoppageSearch" name="stoppageId" required>
                        <x-ui.search-select id="stoppageSearch" name="stoppageId" search="stoppageSearch" choose="chooseStoppage"
                            :chosen="$stopChosen" placeholder="Type a stoppage name"
                            :results="array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'hint' => $s['academy']], $stopResults)" />
                    </x-ui.field>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="route('staffvan.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">{{ $entryId ? 'Save changes' : 'Save entry' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="What can be chosen" icon="info">
                <ul class="space-y-2 text-sm text-ink-muted">
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Your academies, and the stoppages of your academies.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />Approved, active vehicles of your academies that are not on hold.</li>
                    <li class="flex gap-2"><x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" />The employee ID and name are typed as on the school's records.</li>
                </ul>
            </x-ui.card>
            @unless ($entryId)
                <x-ui.card title="After saving" icon="check-circle">
                    <p class="text-sm text-ink-muted">The entry is saved as approved, as in the old system, and shows in the list and in the route app.</p>
                </x-ui.card>
            @endunless
        </x-slot:aside>
    </x-ui.with-aside>
</div>
