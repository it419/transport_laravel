<div class="space-y-6">
    <x-ui.page-header :breadcrumbs="['Home' => route('home'), 'UI kit' => null]" title="UI kit"
                      description="Every component of the design system, working. Local environment only; all rows are sample data.">
        <x-ui.button variant="secondary" icon="file-text">Secondary</x-ui.button>
        <x-ui.button icon="bus">Primary action</x-ui.button>
    </x-ui.page-header>

    <x-ui.alert tone="warning" title="Sample data">Nothing on this page reads or writes real records.</x-ui.alert>

    <div class="grid gap-5 xl:grid-cols-2">
        <x-ui.card title="Buttons" icon="layout-dashboard">
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button>Primary</x-ui.button>
                <x-ui.button variant="secondary">Secondary</x-ui.button>
                <x-ui.button variant="ghost">Ghost</x-ui.button>
                <x-ui.button variant="danger-outline">Danger outline</x-ui.button>
                <x-ui.button variant="danger" x-on:click="$dispatch('open-modal', 'confirm-delete')">Delete…</x-ui.button>
                <x-ui.button size="sm" icon="search">Small</x-ui.button>
                <x-ui.button disabled>Disabled</x-ui.button>
            </div>
        </x-ui.card>

        <x-ui.card title="Badges and tooltips" icon="check-circle">
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.badge tone="success" dot>On time</x-ui.badge>
                <x-ui.badge tone="warning" dot>Late</x-ui.badge>
                <x-ui.badge tone="danger" dot>Absent</x-ui.badge>
                <x-ui.badge tone="neutral" dot>Not marked</x-ui.badge>
                <x-ui.badge tone="primary">Bus</x-ui.badge>
                <x-ui.badge tone="accent">Admin</x-ui.badge>
                <x-ui.tooltip text="Running = on time or late">
                    <button type="button" class="inline-flex items-center gap-1 text-xs text-ink-subtle underline decoration-dotted">What is "running"? <x-ui.icon name="info" class="h-3.5 w-3.5" /></button>
                </x-ui.tooltip>
            </div>
        </x-ui.card>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-ui.stat label="Vehicles" value="1,906" icon="bus"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>966 on the road</x-ui.stat>
        <x-ui.stat label="Staff" value="1,062" icon="users" />
        <x-ui.stat label="Academies" value="181" icon="building" />
        <x-ui.stat label="Routes" value="1,139" icon="route" href="#" />
    </div>

    {{-- Table: search, sort, actions, pagination --}}
    <x-ui.table sticky>
        <x-slot:toolbar>
            <div class="w-full sm:w-64"><x-ui.input icon="search" type="search" placeholder="Search vehicles…" wire:model.live.debounce.250ms="search" aria-label="Search vehicles" /></div>
            <x-ui.select class="w-full sm:w-44" :options="['' => 'All academies', 'Baru Sahib' => 'Baru Sahib', 'Rajgarh' => 'Rajgarh']" aria-label="Academy" />
            <div class="ml-auto flex items-center gap-2">
                <span wire:loading class="text-xs text-ink-subtle">Updating…</span>
                <x-ui.button size="sm" variant="secondary" icon="file-text">Export</x-ui.button>
            </div>
        </x-slot:toolbar>
        <thead>
            <tr>
                <x-ui.th sortable :direction="$sort === 'number' ? $dir : null" wire:click="sortBy('number')">Vehicle</x-ui.th>
                <x-ui.th sortable :direction="$sort === 'academy' ? $dir : null" wire:click="sortBy('academy')">Academy</x-ui.th>
                <x-ui.th>Type</x-ui.th>
                <x-ui.th sortable num :direction="$sort === 'seats' ? $dir : null" wire:click="sortBy('seats')">Seats</x-ui.th>
                <x-ui.th>Today</x-ui.th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody wire:loading.class="opacity-60">
            @forelse ($rows as $row)
                <tr wire:key="{{ $row['number'] }}">
                    <td class="font-medium tabular-nums">{{ $row['number'] }}</td>
                    <td class="text-ink-muted">{{ $row['academy'] }}</td>
                    <td><x-ui.badge>{{ $row['type'] }}</x-ui.badge></td>
                    <td class="num">{{ $row['seats'] }}</td>
                    <td>
                        <x-ui.badge dot :tone="['On time' => 'success', 'Late' => 'warning', 'Absent' => 'danger'][$row['status']] ?? 'neutral'">{{ $row['status'] }}</x-ui.badge>
                    </td>
                    <td class="w-10 text-right">
                        <x-ui.dropdown>
                            <x-ui.dropdown-item icon="file-text" href="#">View</x-ui.dropdown-item>
                            <x-ui.dropdown-item icon="wrench" x-on:click="$dispatch('open-modal', 'edit-vehicle')">Edit</x-ui.dropdown-item>
                            <x-ui.dropdown-item icon="x-circle" danger x-on:click="$dispatch('open-modal', 'confirm-delete')">Delete</x-ui.dropdown-item>
                        </x-ui.dropdown>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <x-ui.empty-state icon="search" title="No vehicles match “{{ $search }}”">
                            <x-ui.button size="sm" variant="secondary" wire:click="$set('search', '')" class="mt-2">Clear search</x-ui.button>
                        </x-ui.empty-state>
                    </td>
                </tr>
            @endforelse
        </tbody>
        <x-slot:footer>
            <x-ui.pagination :paginator="$rows" />
        </x-slot:footer>
    </x-ui.table>

    <div class="grid gap-5 xl:grid-cols-2">
        {{-- Form with validation --}}
        <x-ui.card title="Form" icon="file-text">
            <form wire:submit="save" class="grid gap-4 sm:grid-cols-2">
                <x-ui.field label="RC number" for="rc" name="rc" required hint="Format PB65-AB-1021">
                    <x-ui.input id="rc" name="rc" wire:model="rc" placeholder="PB65-AB-1021" />
                </x-ui.field>
                <x-ui.field label="Academy" for="academy">
                    <x-ui.select id="academy" placeholder="Choose an academy" :options="['1' => 'Baru Sahib', '2' => 'Rajgarh']" />
                </x-ui.field>
                <x-ui.field label="Stoppage (type to search)" for="stopSearch" hint="For lists too long for a select: one page of matches from the server">
                    <x-ui.search-select id="stopSearch" search="stopSearch" choose="chooseStop" :chosen="$stopChosen" :results="$stops" placeholder="Type a stoppage name" />
                </x-ui.field>
                <x-ui.field label="Insurance valid up to" for="ins">
                    <x-ui.input id="ins" type="date" />
                </x-ui.field>
                <x-ui.field label="Seats" for="seats">
                    <x-ui.input id="seats" type="number" min="1" />
                </x-ui.field>
                <x-ui.field label="Remarks" for="remarks" class="sm:col-span-2">
                    <x-ui.textarea id="remarks" placeholder="Anything the inspector should know" />
                </x-ui.field>
                <div class="flex justify-end gap-2 sm:col-span-2">
                    <x-ui.button variant="secondary" type="reset">Reset</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">Save vehicle</span>
                        <span wire:loading wire:target="save">Saving…</span>
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <div class="space-y-5">
            <x-ui.card title="Alerts" icon="info">
                <div class="space-y-2">
                    <x-ui.alert tone="info">Modules open in the current system, already signed in.</x-ui.alert>
                    <x-ui.alert tone="success">Vehicle saved.</x-ui.alert>
                    <x-ui.alert tone="warning">Insurance expires in 12 days.</x-ui.alert>
                    <x-ui.alert tone="danger" title="Could not save">The RC number is already registered.</x-ui.alert>
                </div>
            </x-ui.card>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.card title="Loading" icon="chart"><x-ui.skeleton :lines="4" /></x-ui.card>
                <x-ui.card title="Empty" icon="inbox" flush><x-ui.empty-state title="No routes yet">Add a route to start assigning students.</x-ui.empty-state></x-ui.card>
            </div>
        </div>
    </div>

    <x-ui.modal name="edit-vehicle" title="Edit vehicle" description="Sample dialog with a form.">
        <div class="grid gap-4">
            <x-ui.field label="Vehicle number" for="m-number"><x-ui.input id="m-number" value="PB65-AB-1021" autofocus /></x-ui.field>
            <x-ui.field label="Seats" for="m-seats"><x-ui.input id="m-seats" type="number" value="52" /></x-ui.field>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'edit-vehicle')">Cancel</x-ui.button>
            <x-ui.button x-on:click="$dispatch('close-modal', 'edit-vehicle')">Save</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.confirm name="confirm-delete" title="Delete this vehicle?" confirm="Delete vehicle">
        It is removed from its route and from attendance. Bills already generated stay. This cannot be undone.
    </x-ui.confirm>
</div>
