<div class="space-y-5">
    <x-ui.page-header banner icon="alert-triangle" :breadcrumbs="['Office' => null, 'Issue Notice' => route('managements.show', '34'), 'Issued notices' => route('notice.index'), ($noticeId ? 'Edit' : 'Issue') => null]"
                      :title="$noticeId ? 'Edit notice' : 'Issue notice'"
                      :description="$noticeId ? 'Changes are recorded on the notice. Editing sends no WhatsApp.' : 'The staff member or vendor gets the notice and its document on WhatsApp.'" />

    <x-ui.with-aside>
        <x-ui.card>
            <form wire:submit="save" class="grid gap-6">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-ui.field label="Issue to" for="kind" name="kind" required>
                        <x-ui.select id="kind" name="kind" wire:model.live="kind" :options="\App\Queries\Notice\NoticeQuery::KINDS" />
                    </x-ui.field>
                    <x-ui.field :label="$kind === 'Vendor' ? 'Vendor' : 'Staff member'" for="personId" name="personId" required class="lg:col-span-2">
                        <x-ui.select id="personId" name="personId" wire:model="personId" :placeholder="$kind === 'Vendor' ? 'Select vendor' : 'Select staff member'" :options="$people" />
                    </x-ui.field>
                </div>
                <x-ui.field label="Notice type" for="noticeType" name="noticeType" required>
                    <x-ui.select id="noticeType" name="noticeType" wire:model="noticeType" placeholder="Select notice type" :options="\App\Queries\Notice\NoticeQuery::TYPES" />
                </x-ui.field>
                <x-ui.field label="Description" for="description" name="description" required>
                    <x-ui.textarea id="description" name="description" wire:model="description" rows="5" maxlength="5000" />
                </x-ui.field>
                <x-ui.field label="Notice document" for="document" name="document" :required="! $noticeId">
                    <x-ui.file-drop id="document" model="document" accept=".pdf,.jpg,.jpeg,.png" :current="$currentDocument"
                                    :hint="($noticeId ? 'Optional: replaces the current document. ' : '').'JPG, PNG or PDF, up to '.(\App\Support\LegacyUploads::MAX_KB / 1024).' MB.'" />
                </x-ui.field>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" :href="$noticeId ? route('notice.show', $noticeId) : route('notice.index')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save,document">{{ $noticeId ? 'Save changes' : 'Issue notice' }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
        <x-slot:aside>
            <x-ui.card title="Who can be chosen" icon="info">
                <p class="text-sm text-ink-muted">Active, approved staff and vendors of your academies. A notice to a CTS staff member can only be issued by an admin, as only admins see those.</p>
            </x-ui.card>
            @unless ($noticeId)
                <x-ui.card title="WhatsApp" icon="message">
                    <p class="text-sm text-ink-muted">Sent on saving, worded as in the old system: name, notice type and description, then the document. Each message is recorded on the notice; if one is not sent, it can be sent again from there.</p>
                </x-ui.card>
            @endunless
        </x-slot:aside>
    </x-ui.with-aside>
</div>
