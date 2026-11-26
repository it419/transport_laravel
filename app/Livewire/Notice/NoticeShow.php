<?php

namespace App\Livewire\Notice;

use App\Auth\StaffAcademies;
use App\Queries\Notice\NoticeQuery;
use App\Rules\StorableText;
use App\Services\Notice\NoticeMessages;
use App\Services\Notice\Notices;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One notice: its document, WhatsApp messages (send again, IN3), changes (IN4) and deleting it (IN5). */
#[Layout('layouts.app')]
class NoticeShow extends Component
{
    public const SEND_LIMIT = 10;

    #[Locked]
    public int $noticeId;

    public string $remarks = '';

    public function mount(int $notice): void
    {
        $this->noticeId = $notice;
        $this->notice();
    }

    public function sendAgain(NoticeMessages $messages): void
    {
        Gate::authorize('menu', 'issue_notice');
        $this->notice();
        if (! $messages->lastFailed($this->noticeId)) {
            return;
        }
        if (RateLimiter::hit('notice-send:'.auth()->id(), 600) > self::SEND_LIMIT) { // counted first (hardening H10)
            $this->dispatch('toast', message: 'Too many sends in a short time; wait a few minutes.', tone: 'warning');

            return;
        }
        $sent = $messages->resend($this->noticeId, (int) auth()->id());
        $this->dispatch('toast', message: $sent ? 'WhatsApp sent.' : 'The WhatsApp was not sent in full; see the messages.', tone: $sent ? 'success' : 'warning');
    }

    public function delete(Notices $notices)
    {
        Gate::authorize('menu', 'deactivate_issuenotice');
        $this->notice();
        $this->validate(['remarks' => ['nullable', 'string', 'max:500', new StorableText]]);
        try {
            $notices->delete($this->noticeId, (int) auth()->id(), $this->remarks);
        } catch (RecordNotFoundException) {
            abort(404);
        }

        return redirect()->route('notice.index')->with('toast', ['message' => 'Notice deleted.', 'tone' => 'success']);
    }

    private function notice(): object
    {
        Gate::authorize('menu', 'issuenotice');

        return app(NoticeQuery::class)->find($this->noticeId, StaffAcademies::of(auth()->user())) ?? abort(404);
    }

    public function render(NoticeQuery $query, NoticeMessages $messages, LegacyUploads $uploads)
    {
        $n = $this->notice();

        return view('livewire.notice.notice-show', [
            'n' => $n,
            'messages' => $query->messages($this->noticeId),
            'changes' => $query->changes($this->noticeId),
            'lastFailed' => $messages->lastFailed($this->noticeId),
            'documentHere' => $uploads->path(Notices::DOCUMENTS, $n->notice_document) !== null,
            'canEdit' => Gate::allows('menu', 'update_issue_notice'),
            'canSend' => Gate::allows('menu', 'issue_notice'),
            'canDelete' => Gate::allows('menu', 'deactivate_issuenotice'),
        ])->title('Notice to '.trim((string) $n->person_name));
    }
}
