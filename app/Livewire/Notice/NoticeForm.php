<?php

namespace App\Livewire\Notice;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Notice\NoticeQuery;
use App\Rules\AllowedDocument;
use App\Rules\StorableText;
use App\Services\Notice\NoticeMessages;
use App\Services\Notice\Notices;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Issue / edit a notice (CI3 Issuenotice::issue_notice + save_issue_notice + update_issue_notice; decisions IN2–IN4). */
#[Layout('layouts.app')]
class NoticeForm extends Component
{
    use ReauthorizesOnUpdate;

    use WithFileUploads;

    /** Each new notice sends WhatsApp: at most this many per person in 10 minutes. */
    public const SAVE_LIMIT = 30;

    #[Locked]
    public ?int $noticeId = null;

    /** The edited notice's person: still accepted if they left or moved academy since. */
    #[Locked]
    public ?string $currentKind = null;

    #[Locked]
    public ?int $currentPerson = null;

    #[Locked]
    public ?string $currentDocument = null;

    public string $kind = 'Staff';

    public ?int $personId = null;

    public string $noticeType = '';

    public string $description = '';

    /** @var TemporaryUploadedFile|null */
    public $document = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', $this->noticeId === null ? 'issue_notice' : 'update_issue_notice');
    }

    public function mount(NoticeQuery $query, ?int $notice = null): void
    {
        $this->noticeId = $notice;
        $this->authorizeAccess();
        if ($notice === null) {
            return;
        }
        $row = $query->find($notice, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->kind = $row->staff_type === 'Vendor' ? 'Vendor' : 'Staff';
        $this->personId = (int) ($this->kind === 'Vendor' ? $row->vendor_id : $row->staff_id) ?: null;
        $this->currentKind = $this->kind;
        $this->currentPerson = $this->personId;
        $this->noticeType = (string) $row->notice_type;
        $this->description = trim((string) $row->description);
        $this->currentDocument = trim((string) $row->notice_document) !== '' && $row->notice_document !== '0' ? (string) $row->notice_document : null;
    }

    public function updatedKind(): void
    {
        $this->personId = $this->kind === $this->currentKind ? $this->currentPerson : null;
    }

    protected function rules(): array
    {
        $people = array_keys($this->people(app(NoticeQuery::class)));

        return [
            'kind' => ['required', Rule::in(array_keys(NoticeQuery::KINDS))],
            'personId' => ['required', 'integer', Rule::in($people)],
            'noticeType' => ['required', Rule::in(array_keys(NoticeQuery::TYPES))],
            'description' => ['required', 'string', 'max:5000', new StorableText],
            'document' => [$this->noticeId === null ? 'required' : 'nullable', 'file', 'extensions:jpg,jpeg,png,pdf', 'max:'.LegacyUploads::MAX_KB, new AllowedDocument],
        ];
    }

    protected function messages(): array
    {
        return ['personId.in' => 'Choose an active person of your academies.', 'document.extensions' => 'Upload a JPG, PNG or PDF.'];
    }

    protected function validationAttributes(): array
    {
        return ['personId' => $this->kind === 'Vendor' ? 'vendor' : 'staff member', 'noticeType' => 'notice type'];
    }

    public function save(Notices $notices, NoticeMessages $messages)
    {
        Gate::authorize('menu', $this->noticeId === null ? 'issue_notice' : 'update_issue_notice');
        $this->validate();
        $fields = ['kind' => $this->kind, 'person_id' => (int) $this->personId, 'notice_type' => $this->noticeType, 'description' => $this->description];

        if ($this->noticeId !== null) {
            app(NoticeQuery::class)->find($this->noticeId, StaffAcademies::of(auth()->user())) ?? abort(404);
            try {
                $changed = $notices->update($this->noticeId, $fields, $this->document, (int) auth()->id());
            } catch (RecordNotFoundException) {
                abort(404);
            }

            return redirect()->route('notice.show', $this->noticeId)
                ->with('toast', ['message' => $changed ? 'Notice updated.' : 'Nothing changed.', 'tone' => $changed ? 'success' : 'info']);
        }

        // Counted before the work (hit, then compare): parallel saves cannot all pass the check first (hardening H10).
        if (RateLimiter::hit('notice-save:'.auth()->id(), 600) > self::SAVE_LIMIT) {
            $this->addError('description', 'Too many notices issued in a short time; wait a few minutes and save again.');

            return null;
        }
        // Save pressed twice: the notice (and its WhatsApp) once per form.
        if (! Cache::add('notice-form-saved:'.$this->getId(), true, 300)) {
            return redirect()->route('notice.index');
        }
        try {
            $id = $notices->create($fields, $this->document, (int) auth()->id());
        } catch (\Throwable $e) {
            Cache::forget('notice-form-saved:'.$this->getId());

            throw $e;
        }
        $sent = $messages->send($id, (int) auth()->id());

        return redirect()->route('notice.show', $id)->with('toast', $sent
            ? ['message' => 'Notice issued. WhatsApp sent.', 'tone' => 'success']
            : ['message' => 'Notice issued, but the WhatsApp was not sent in full; see the notice.', 'tone' => 'warning']);
    }

    /** @return array<int, string> the people of the chosen kind, plus the edited notice's own person */
    private function people(NoticeQuery $query): array
    {
        $allowed = StaffAcademies::of(auth()->user());
        $people = $this->kind === 'Vendor' ? $query->vendorChoices($allowed) : $query->staffChoices($allowed);
        if ($this->currentPerson !== null && $this->kind === $this->currentKind && ! isset($people[$this->currentPerson])) {
            $people[$this->currentPerson] = trim((string) ($this->kind === 'Vendor'
                ? DB::table('vendor')->where('vendor_id', $this->currentPerson)->value('vendor_name')
                : DB::table('staff')->where('staff_id', $this->currentPerson)->selectRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) as n")->value('n'))).' (no longer active here)';
        }

        return $people;
    }

    public function render(NoticeQuery $query)
    {
        return view('livewire.notice.notice-form', [
            'people' => $this->people($query),
        ])->title($this->noticeId ? 'Edit notice' : 'Issue notice');
    }
}
