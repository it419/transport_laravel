<div class="space-y-5">
    <x-ui.page-header banner icon="route" :breadcrumbs="['Routes & Students' => null, 'Route Assign Management' => route('managements.show', '53'), 'Vehicle routes' => route('routeassign.index'), ($routeId ? 'Edit' : 'Add') => null]"
                      :title="$routeId ? 'Edit route' : 'Add route'"
                      description="A named route of an academy for one vehicle type. Assign its vehicle from the route page." />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Zone" for="zoneId" name="zoneId" required>
                        <x-ui.select id="zoneId" name="zoneId" wire:model.live="zoneId" placeholder="Select zone" :options="$zones" />
                    </x-ui.field>
                    <x-ui.field label="Academy" for="academyId" name="academyId" required>
                        <x-ui.select id="academyId" name="academyId" wire:model="academyId" :placeholder="$zoneId ? 'Select academy' : 'Choose a zone first'" :options="$academies" :disabled="! $zoneId" />
                    </x-ui.field>
                    <x-ui.field label="Vehicle type" for="subType" name="subType" required>
                        <x-ui.select id="subType" name="subType" wire:model="subType" placeholder="Select vehicle type" :options="$types" />
                    </x-ui.field>
                </div>
                <div class="grid gap-4 lg:grid-cols-2">
                    <x-ui.field label="Route name" for="routeName" name="routeName" required>
                        <x-ui.input id="routeName" name="routeName" wire:model="routeName" maxlength="255" placeholder="School bus route 1" />
                    </x-ui.field>
                    <x-ui.field label="Reason" for="reason" name="reason">
                        <x-ui.select id="reason" name="reason" wire:model="reason" placeholder="No reason given" :options="\App\Queries\RouteAssign\RouteAssignQuery::REASONS" />
                    </x-ui.field>
                </div>
                <x-ui.field label="Remarks" for="remarks" name="remarks">
                    <x-ui.textarea id="remarks" name="remarks" wire:model="remarks" rows="3" maxlength="2000" />
                </x-ui.field>
                <x-ui.field label="Document" for="document" name="document">
                    <x-ui.file-drop id="document" model="document" accept=".pdf,.jpg,.jpeg,.png" :current="$currentDocument"
                                    :hint="'Optional. JPG, PNG or PDF, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$routeId ? route('routeassign.show', $routeId) : route('routeassign.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">{{ $routeId ? 'Save changes' : 'Add route' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Names" icon="info">
                <p class="text-sm text-ink-muted">A name can be used once per vehicle type in an academy (capitals and spaces do not count), as in the old system.</p>
            </x-ui.card>
        </x-slot:aside>
    </x-ui.with-aside>
</div>
