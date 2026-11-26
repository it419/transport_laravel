<?php

namespace App\Livewire\Notice;

use App\Auth\StaffAcademies;
use App\Queries\Notice\NoticeQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Notice listing (CI3 Issuenotice::issuenotice + issuenotice_listing; decisions IN1, IN6). */
#[Layout('layouts.app')]
#[Title('Issued notices')]
class NoticeList extends Component
{
    use WithPagination;

    #[Url]
    public ?int $year = null;

    #[Url]
    public ?int $month = null;

    #[Url]
    public string $type = '';

    #[Url]
    public string $kind = '';

    #[Url]
    public ?int $academy = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'issuenotice');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /**
     * The filters that apply: values outside the options are ignored (shared with the CSV).
     *
     * @return array{year: ?int, month: ?int, type: ?string, kind: ?string, academy: ?int}
     */
    public static function filters(array $input, NoticeQuery $query, ?array $allowed): array
    {
        $int = fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : null;
        $year = $int($input['year'] ?? null);
        $month = $int($input['month'] ?? null);
        $academy = $int($input['academy'] ?? null);
        $type = is_string($input['type'] ?? null) ? $input['type'] : '';
        $kind = is_string($input['kind'] ?? null) ? $input['kind'] : '';

        return [
            'year' => in_array($year, $query->years($allowed), true) ? $year : null,
            'month' => $month !== null && $month >= 1 && $month <= 12 ? $month : null,
            'type' => isset(NoticeQuery::TYPES[$type]) ? $type : null,
            'kind' => isset(NoticeQuery::KINDS[$kind]) ? $kind : null,
            'academy' => $academy !== null && isset($query->academyOptions($allowed)[$academy]) ? $academy : null,
        ];
    }

    public function render(NoticeQuery $query)
    {
        Gate::authorize('menu', 'issuenotice');
        $allowed = StaffAcademies::of(auth()->user());
        $input = ['year' => $this->year, 'month' => $this->month, 'type' => $this->type, 'kind' => $this->kind, 'academy' => $this->academy];
        $filters = self::filters($input, $query, $allowed);

        return view('livewire.notice.notice-list', [
            'rows' => $query->listing($allowed, $filters)->paginate(NoticeQuery::PER_PAGE),
            'years' => array_combine($query->years($allowed), $query->years($allowed)) ?: [],
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => now()->startOfYear()->month($m)->format('F')])->all(),
            'academies' => $query->academyOptions($allowed),
            'filtered' => array_filter($filters, fn ($v) => $v !== null) !== [],
            'csv' => route('notice.export', array_filter($filters, fn ($v) => $v !== null)),
            'canAdd' => Gate::allows('menu', 'issue_notice'),
        ]);
    }
}
