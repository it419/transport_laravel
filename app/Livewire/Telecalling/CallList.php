<?php

namespace App\Livewire\Telecalling;

use App\Queries\Telecalling\CallQuery;
use App\Services\Telecalling\CallAccess;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Telecalling Listing (CI3 Telecalling::telecalling + telecalling_listing; decisions TC1, TC2). */
#[Layout('layouts.app')]
#[Title('Telecalling')]
class CallList extends Component
{
    use WithPagination;

    public const STATES = ['open' => 'Open', 'resolved' => 'Resolved'];

    /** Only the calls assigned to me (forced for staff without the listing permission). */
    #[Url]
    public bool $mine = false;

    #[Url]
    public ?int $year = null;

    #[Url]
    public ?int $month = null;

    #[Url]
    public string $state = '';

    #[Url]
    public ?int $assignee = null;

    public function mount(CallAccess $access): void
    {
        if (! $access->canListAll(auth()->user())) {
            $this->mine = true;
        }
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function render(CallQuery $query, CallAccess $access)
    {
        $user = auth()->user();
        $all = $access->canListAll($user);
        if (! $all) {
            $this->mine = true;
        }
        $allowed = $access->academies($user);
        $years = $query->yearOptions();
        $assignees = $all ? $query->assigneeOptions($allowed) : [];
        $year = $this->year !== null && isset($years[$this->year]) ? $this->year : null;
        $month = $this->month !== null && $this->month >= 1 && $this->month <= 12 ? $this->month : null;

        return view('livewire.telecalling.call-list', [
            'rows' => $query->listing($allowed, $this->mine ? (int) $user->getAuthIdentifier() : null, $year, $month,
                isset(self::STATES[$this->state]) ? $this->state : '', $this->assignee !== null && isset($assignees[$this->assignee]) ? $this->assignee : null)
                ->paginate(CallQuery::PER_PAGE),
            'all' => $all,
            'years' => $years,
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => now()->startOfYear()->month($m)->format('F')])->all(),
            'states' => self::STATES,
            'assignees' => $assignees,
            'myOpen' => $query->assignedOpenCount((int) $user->getAuthIdentifier()),
            'canAdd' => Gate::allows('menu', 'add_telecalling'),
        ]);
    }
}
