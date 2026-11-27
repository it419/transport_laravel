<?php

namespace App\Livewire\Generators;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Generators\GeneratorQuery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The bill list (CI3 generator_bills + generator_bill_listing): active bills of the user's academies; filters month, academy, approval; CSV and report. */
#[Layout('layouts.app')]
#[Title('Generator bills')]
class BillList extends Component
{
    use ReauthorizesOnUpdate;
    use WithPagination;

    #[Url]
    public ?int $year = null;

    #[Url]
    public ?int $month = null;

    #[Url]
    public ?int $academy = null;

    #[Url]
    public string $approval = '';

    protected function authorizeAccess(): void
    {
        GeneratorAccess::authorize('generator_bills');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /** @return array{year: ?int, month: ?int, academy: ?int, approval: ?string} the filters that apply (shared with the CSV and the report) */
    public static function filters(array $input, array $academies): array
    {
        $int = fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : null;
        $year = $int($input['year'] ?? null);
        $month = $int($input['month'] ?? null);
        $academy = $int($input['academy'] ?? null);

        return [
            'year' => $year !== null && $year >= 2000 && $year <= 2100 ? $year : null,
            'month' => $month !== null && $month >= 1 && $month <= 12 ? $month : null,
            'academy' => $academy !== null && isset($academies[$academy]) ? $academy : null,
            'approval' => is_string($input['approval'] ?? null) && isset(GeneratorQuery::APPROVALS[$input['approval']]) ? $input['approval'] : null,
        ];
    }

    public function render(GeneratorQuery $query)
    {
        $academies = $query->academyChoices(GeneratorAccess::academies());
        $f = self::filters(['year' => $this->year, 'month' => $this->month, 'academy' => $this->academy, 'approval' => $this->approval], $academies);
        $rows = $query->bills(GeneratorAccess::academies(), $f['year'], $f['month'], $f['academy'], $f['approval'])->paginate(GeneratorQuery::PER_PAGE);
        $exports = array_filter($f, fn ($v) => $v !== null);

        return view('livewire.generators.bill-list', [
            'rows' => $rows,
            'about' => $query->describeBills($rows->items()),
            'academies' => $academies,
            'years' => array_combine($r = range((int) now()->year, 2023), $r),
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => now()->setDate(2026, $m, 1)->format('F')])->all(),
            'canView' => GeneratorAccess::allows('view_generator_bill'),
            'canAdd' => GeneratorAccess::allows('add_generator_bill'),
            'canExport' => GeneratorAccess::allows('csv_download'),
            'csv' => route('generators.bills.export', $exports),
            'report' => route('generators.bills.report', $exports),
        ]);
    }
}
