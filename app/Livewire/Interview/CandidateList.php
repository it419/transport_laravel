<?php

namespace App\Livewire\Interview;

use App\Queries\Interview\InterviewCandidateQuery;
use App\Rules\StorableText;
use App\Services\Interview\InterviewCandidates;
use App\Services\Interview\InterviewLists;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Candidate list (CI3 Interview::interview + interview_listing + approve/unapprove dialogs). */
#[Layout('layouts.app')]
#[Title('Interview candidates')]
class CandidateList extends Component
{
    use WithPagination;

    #[Url(as: 'role')]
    public ?int $roleId = null;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $sort = 'added_date';

    #[Url]
    public string $dir = 'desc';

    #[Locked]
    public ?int $approvingId = null;

    public string $approveRemarks = '';

    public string $approveSalary = '';

    public ?int $approveAcademyId = null;

    #[Locked]
    public ?int $unapprovingId = null;

    public ?int $unapproveReason = null;

    public string $unapproveRemarks = '';

    public function mount(): void
    {
        Gate::authorize('menu', 'interview');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['roleId', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $column): void
    {
        $this->dir = $this->sort === $column && $this->dir === 'asc' ? 'desc' : 'asc';
        $this->sort = in_array($column, InterviewCandidateQuery::SORTS, true) ? $column : 'added_date';
        $this->resetPage();
    }

    public function openApprove(InterviewCandidateQuery $query, int $id): void
    {
        Gate::authorize('menu', 'interview');
        abort_unless(InterviewCandidates::canApprove(auth()->user()), 403);
        abort_if($query->find($id) === null, 404);
        $this->reset('approveRemarks', 'approveSalary', 'approveAcademyId');
        $this->resetValidation();
        $this->approvingId = $id;
        $this->dispatch('open-modal', 'approve-candidate');
    }

    public function saveApprove(InterviewCandidates $candidates): void
    {
        Gate::authorize('menu', 'interview'); // the module permission too, checked on the action (hardening H8)
        abort_unless(InterviewCandidates::canApprove(auth()->user()) && $this->approvingId !== null, 403);
        $data = $this->validate([
            'approveRemarks' => ['nullable', 'string', 'max:111', new StorableText],
            'approveSalary' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'approveAcademyId' => ['nullable', 'integer', Rule::exists('academy', 'academy_id')],
        ], [], ['approveRemarks' => 'remarks', 'approveSalary' => 'salary', 'approveAcademyId' => 'academy']);

        $done = $candidates->approve(
            $this->approvingId,
            (string) $data['approveRemarks'],
            $data['approveSalary'] === null || $data['approveSalary'] === '' ? null : (int) $data['approveSalary'],
            $data['approveAcademyId'] ?? null,
        );

        $this->approvingId = null;
        $this->dispatch('close-modal', 'approve-candidate');
        $this->dispatch('toast', ...($done ? ['message' => 'Candidate approved.', 'tone' => 'success']
            : ['message' => 'This candidate was already approved; nothing changed.', 'tone' => 'info']));
    }

    public function openUnapprove(InterviewCandidateQuery $query, int $id): void
    {
        Gate::authorize('menu', 'interview');
        abort_unless(InterviewCandidates::canApprove(auth()->user()), 403);
        abort_if($query->find($id) === null, 404);
        $this->reset('unapproveReason', 'unapproveRemarks');
        $this->resetValidation();
        $this->unapprovingId = $id;
        $this->dispatch('open-modal', 'unapprove-candidate');
    }

    public function saveUnapprove(InterviewCandidates $candidates): void
    {
        Gate::authorize('menu', 'interview');
        abort_unless(InterviewCandidates::canApprove(auth()->user()) && $this->unapprovingId !== null, 403);
        $data = $this->validate([
            'unapproveReason' => ['nullable', 'integer', Rule::in(array_keys(InterviewLists::UNAPPROVE_REASONS))],
            'unapproveRemarks' => ['nullable', 'string', 'max:111', new StorableText],
        ], [], ['unapproveReason' => 'reason', 'unapproveRemarks' => 'remarks']);

        $done = $candidates->unapprove($this->unapprovingId, $data['unapproveReason'] ?? null, (string) $data['unapproveRemarks']);

        $this->unapprovingId = null;
        $this->dispatch('close-modal', 'unapprove-candidate');
        $this->dispatch('toast', ...($done ? ['message' => 'Candidate unapproved.', 'tone' => 'success']
            : ['message' => 'This candidate is not approved; nothing changed.', 'tone' => 'info']));
    }

    public function render(InterviewCandidateQuery $query)
    {
        $canApprove = InterviewCandidates::canApprove(auth()->user());

        return view('livewire.interview.candidate-list', [
            'rows' => $query->listing($this->roleId, $this->search, $this->sort, $this->dir)->paginate(InterviewCandidateQuery::PER_PAGE),
            'roles' => $query->roleOptions(),
            'academies' => $canApprove ? $query->academyOptions() : [],
            'canAdd' => Gate::allows('menu', 'add_interview'),
            'canEdit' => Gate::allows('menu', 'add_interview') && Gate::allows('menu', 'update_interview'),
            'canView' => Gate::allows('menu', 'view_interview_candidate'),
            'canApprove' => $canApprove,
        ]);
    }
}
