<?php

namespace App\Livewire\Telecalling;

use App\Queries\Telecalling\CallQuery;
use App\Rules\StorableText;
use App\Services\Telecalling\CallAccess;
use App\Services\Telecalling\CallMessages;
use App\Services\Telecalling\Calls;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One call (CI3 Telecalling::view_telecalling) and resolving / reopening it with a note (verify_telecalling; TC2, TC3). */
#[Layout('layouts.app')]
class CallShow extends Component
{
    public const DECIDE_LIMIT = 10;

    #[Locked]
    public int $callId;

    public string $note = '';

    public function mount(CallAccess $access, int $call): void
    {
        $access->viewable(auth()->user(), $call);
        $this->callId = $call;
    }

    public function resolve(Calls $calls, CallMessages $messages, CallAccess $access): void
    {
        $this->decide(true, $calls, $messages, $access);
    }

    public function reopen(Calls $calls, CallMessages $messages, CallAccess $access): void
    {
        $this->decide(false, $calls, $messages, $access);
    }

    private function decide(bool $resolved, Calls $calls, CallMessages $messages, CallAccess $access): void
    {
        $call = $access->viewable(auth()->user(), $this->callId);
        abort_unless($access->canResolve(auth()->user(), $call), 403);
        $this->validate(['note' => ['required', 'string', 'max:500', new StorableText]], [], ['note' => 'note']);
        // Each change messages the caller: at most 10 per person in 10 minutes (review M2).
        if (RateLimiter::hit('telecalling-decide:'.auth()->id(), 600) > self::DECIDE_LIMIT) { // counted first (hardening H10)
            $this->dispatch('toast', message: 'Too many changes in a short time; try again in a few minutes.', tone: 'warning');

            return;
        }

        try {
            $calls->resolve($this->callId, $resolved, $this->note, (int) auth()->id());
        } catch (RecordNotFoundException) {
            $this->dispatch('toast', message: $resolved ? 'This call was already resolved.' : 'This call was already open.', tone: 'info');

            return;
        }
        $told = $messages->decided($this->callId, $resolved);
        $this->reset('note');
        $this->dispatch('close-modal', 'decide-call');
        $this->dispatch('toast', message: ($resolved ? 'Call resolved.' : 'Call reopened.').($told ? ' The caller was told on WhatsApp.' : ' The WhatsApp to the caller could not be sent.'),
            tone: $told ? 'success' : 'warning');
    }

    public function render(CallQuery $query, CallAccess $access)
    {
        $call = $access->viewable(auth()->user(), $this->callId);
        $academies = $access->academies(auth()->user());

        return view('livewire.telecalling.call-show', [
            'c' => $call,
            'resolved' => (int) $call->resolve === 1,
            'history' => $query->resolutions($this->callId),
            'messages' => $query->messages($this->callId),
            'canResolve' => $access->canResolve(auth()->user(), $call),
            'canEdit' => Gate::allows('menu', 'update_telecalling') && ($academies === null || in_array((int) $call->academy_id, $academies, true)),
        ])->title('Ticket '.$call->ticket_no);
    }
}
