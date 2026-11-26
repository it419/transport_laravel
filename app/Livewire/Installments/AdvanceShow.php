<?php

namespace App\Livewire\Installments;

use App\Queries\Installments\AdvanceQuery;
use App\Queries\Installments\Recovery;
use App\Services\Installments\AdvanceEmails;
use App\Services\Installments\AdvanceRefused;
use App\Services\Installments\Advances;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * An advance's page (CI3 Installments::view + approve + unapprove + recovery + view_ledger): who and why, how much has
 * come back and from what, the ledger (view_ledger), the emails sent (IN1); Approve / Unapprove after a confirm dialog for
 * admin, HR and office staff type 2 (IN3).
 */
#[Layout('layouts.app')]
class AdvanceShow extends Component
{
    /** emails sent again per user in 10 minutes (each goes to up to four people) */
    public const RESEND_LIMIT = 10;

    #[Locked]
    public int $advanceId;

    #[Locked]
    public bool $pendingApprove = true;

    public function mount(int $advance, AdvanceQuery $query): void
    {
        AdvanceAccess::authorize('index');
        $query->find($advance, AdvanceAccess::inspector()) ?? abort(404);
        $this->advanceId = $advance;
    }

    private function advance(): object
    {
        return app(AdvanceQuery::class)->find($this->advanceId, AdvanceAccess::inspector()) ?? abort(404);
    }

    public function confirmDecision(bool $approve): void
    {
        AdvanceAccess::authorize('index');
        abort_unless(AdvanceAccess::mayApprove(), 403);
        $row = $this->advance();
        abort_unless($approve ? (string) $row->approve !== '1' : (string) $row->approve === '1', 403);
        $this->pendingApprove = $approve;
        $this->dispatch('open-modal', 'advance-decision');
    }

    public function decide(Advances $advances): void
    {
        AdvanceAccess::authorize('index');
        abort_unless(AdvanceAccess::mayApprove(), 403);
        $this->advance();
        try {
            $this->pendingApprove ? $advances->approve($this->advanceId, (int) auth()->id()) : $advances->unapprove($this->advanceId, (int) auth()->id());
        } catch (AdvanceRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        if (! $this->pendingApprove) {
            $this->dispatch('toast', message: 'Advance unapproved.', tone: 'success');

            return;
        }
        $mail = DB::table(AdvanceEmails::LOG)->where('module', 'advance_payment')->where('reference_id', $this->advanceId)->where('event_type', 'approved')
            ->orderByDesc('id')->value('status');
        $this->dispatch('toast', message: $mail === 'sent' ? 'Advance approved. The approval email is sent.'
            : 'Advance approved. The approval email was not sent; it can be sent again below.', tone: $mail === 'sent' ? 'success' : 'warning');
    }

    public function sendAgain(int $log, AdvanceEmails $emails): void
    {
        AdvanceAccess::authorize('index');
        abort_unless(AdvanceAccess::mayApprove() || AdvanceAccess::allows('add'), 403);
        $this->advance();
        abort_unless(DB::table(AdvanceEmails::LOG)->where('id', $log)->where('reference_id', $this->advanceId)->exists(), 404);
        if (RateLimiter::hit('advance-email:'.auth()->id(), 600) > self::RESEND_LIMIT) {
            $this->dispatch('toast', message: 'Too many emails sent again in a short time; wait a few minutes.', tone: 'danger');

            return;
        }
        try {
            $sent = $emails->sendAgain($log); // the failed row is claimed first: a second press sends nothing
        } catch (AdvanceRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        }
        $this->dispatch('toast', message: $sent ? 'Email sent.' : 'The email was not sent; it is listed again with "Send again".', tone: $sent ? 'success' : 'danger');
    }

    public function render(AdvanceQuery $query, Recovery $recovery, AdvanceEmails $emails)
    {
        AdvanceAccess::authorize('index');
        $row = $this->advance();

        return view('livewire.installments.advance-show', [
            'advance' => $row,
            'about' => $query->describe([$row])[$row->id],
            'recovery' => $recovery->of($row),
            'ledger' => AdvanceAccess::allows('view_ledger') ? $recovery->ledger($row) : null,
            'emails' => $emails->forAdvance($this->advanceId),
            'creator' => trim((string) DB::table('staff')->where('staff_id', (int) $row->created_by)->selectRaw("CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')) as n")->value('n')),
            'canDecide' => AdvanceAccess::mayApprove(),
            'canResend' => AdvanceAccess::mayApprove() || AdvanceAccess::allows('add'),
            'canEdit' => AdvanceAccess::allows('edit_installments') && Advances::editable($row),
        ])->title('Advance #'.$row->id);
    }
}
