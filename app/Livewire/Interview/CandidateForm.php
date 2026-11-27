<?php

namespace App\Livewire\Interview;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Interview\InterviewCandidateQuery;
use App\Rules\StorableText;
use App\Services\Interview\InterviewCandidates;
use App\Services\Interview\InterviewLists;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Add / edit a candidate (CI3 Interview::add_interview + save_interview + update_interview). */
#[Layout('layouts.app')]
class CandidateForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $candidateId = null;

    public ?int $role_id = null;

    public string $name = '';

    public string $mobile_no = '';

    public string $qualification = '';

    public string $experience = '';

    public string $prev_salary = '';

    public string $prev_emp = '';

    public ?int $int_info = null;

    public string $reference = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', 'add_interview');
        if ($this->candidateId !== null) {
            Gate::authorize('menu', 'update_interview');
        }
    }

    public function mount(InterviewCandidateQuery $query, ?int $candidate = null): void
    {
        $this->candidateId = $candidate;
        $this->authorizeAccess();

        if ($candidate === null) {
            return;
        }

        $row = $query->find($candidate) ?? abort(404);

        $this->candidateId = (int) $row->int_id;
        $this->role_id = (int) $row->role_id ?: null;
        foreach (['name', 'mobile_no', 'qualification', 'experience', 'prev_salary', 'prev_emp', 'reference'] as $field) {
            $this->{$field} = (string) $row->{$field};
        }
        $this->int_info = (int) $row->int_info ?: null;
    }

    protected function rules(): array
    {
        return [
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'name' => ['required', 'string', 'max:111', new StorableText],
            'mobile_no' => ['required', 'digits_between:10,12'],
            'qualification' => ['nullable', 'string', 'max:55', new StorableText],
            'experience' => ['nullable', 'string', 'max:25', new StorableText],
            'prev_salary' => ['nullable', 'string', 'max:11', new StorableText],
            'prev_emp' => ['nullable', 'string', 'max:111', new StorableText],
            'int_info' => ['required', 'integer', Rule::in(array_keys(InterviewLists::PLATFORMS))],
            'reference' => ['required_if:int_info,'.InterviewLists::PLATFORM_REFERENCE, 'nullable', 'string', 'max:111', new StorableText],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'role_id' => 'role', 'mobile_no' => 'mobile number',
            'prev_salary' => 'previous salary', 'prev_emp' => 'previous employer', 'int_info' => 'where the candidate found us',
        ];
    }

    public function save(InterviewCandidates $candidates)
    {
        Gate::authorize('menu', 'add_interview');
        $fields = $this->validate();

        if ($this->candidateId === null) {
            $candidates->create($fields, (int) auth()->id());
            $message = 'Interview Candidate saved successfully';
        } else {
            Gate::authorize('menu', 'update_interview');
            $candidates->update($this->candidateId, $fields);
            $message = 'Interview Candidate record updated successfully';
        }

        return redirect()->route('interview.index')->with('toast', ['message' => $message, 'tone' => 'success']);
    }

    public function render(InterviewCandidateQuery $query)
    {
        $digits = preg_replace('/\D/', '', $this->mobile_no);

        return view('livewire.interview.candidate-form', [
            'roles' => $query->roleOptions(),
            // Side panel: the same mobile number already on record (checked once 10 digits are typed).
            'sameMobile' => strlen((string) $digits) >= 10 ? $query->withMobile($this->mobile_no, $this->candidateId) : null,
            'summary' => $query->recentSummary(),
        ])
            ->title($this->candidateId ? 'Edit candidate' : 'Add candidate');
    }
}
