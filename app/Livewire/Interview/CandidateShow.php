<?php

namespace App\Livewire\Interview;

use App\Queries\Interview\InterviewCandidateQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One candidate (CI3 Interview::view_interview_candidate; CI3's view never showed the role: fixed). */
#[Layout('layouts.app')]
class CandidateShow extends Component
{
    #[Locked]
    public int $candidateId;

    public function mount(InterviewCandidateQuery $query, int $candidate): void
    {
        Gate::authorize('menu', 'view_interview_candidate');
        $query->find($candidate) ?? abort(404);
        $this->candidateId = $candidate;
    }

    public function render(InterviewCandidateQuery $query)
    {
        $row = $query->find($this->candidateId) ?? abort(404);

        return view('livewire.interview.candidate-show', [
            'r' => $row,
            'canEdit' => Gate::allows('menu', 'add_interview') && Gate::allows('menu', 'update_interview'),
        ])->title(\App\Support\Name::display($row->name));
    }
}
