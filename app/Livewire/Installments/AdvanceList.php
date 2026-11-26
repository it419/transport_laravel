<?php

namespace App\Livewire\Installments;

use App\Queries\Installments\AdvanceQuery;
use App\Queries\Installments\Recovery;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Advance Payments (CI3 Installments::index + installments_list): advances still being recovered, newest first, with
 * who, reason, amount and how much has come back; fully recovered ones on request (IN2); filters approval date, staff
 * and vendor.
 */
#[Layout('layouts.app')]
#[Title('Advance payments')]
class AdvanceList extends Component
{
    use WithPagination;

    #[Url(as: 'date')]
    public string $approvalDate = '';

    #[Url]
    public ?int $staff = null;

    #[Url]
    public ?int $vendor = null;

    #[Url]
    public bool $recovered = false;

    #[Url]
    public bool $waiting = false;

    public function mount(): void
    {
        AdvanceAccess::authorize('index');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /** @return array{date: ?string, staff: ?int, vendor: ?int} the filters that apply (shared with the CSV and the report) */
    public static function filters(array $input): array
    {
        $int = fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : null;
        $date = is_string($input['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input['date']) === 1 ? $input['date'] : null;

        return ['date' => $date, 'staff' => $int($input['staff'] ?? null), 'vendor' => $int($input['vendor'] ?? null)];
    }

    public function render(AdvanceQuery $query, Recovery $recovery)
    {
        AdvanceAccess::authorize('index');
        $inspector = AdvanceAccess::inspector();
        $filters = self::filters(['date' => $this->approvalDate, 'staff' => $this->staff, 'vendor' => $this->vendor]);
        $rows = $query->listing($inspector, $filters['date'], $inspector === null ? $filters['staff'] : null, $filters['vendor'], $this->recovered, $this->waiting)
            ->paginate(AdvanceQuery::PER_PAGE);
        $exports = array_filter($filters, fn ($v) => $v !== null);

        return view('livewire.installments.advance-list', [
            'rows' => $rows,
            'about' => $query->describe($rows->items()),
            'recovery' => collect($rows->items())->mapWithKeys(fn ($r) => [$r->id => $recovery->of($r)])->all(),
            'staffChoices' => $inspector === null ? $query->staffFilter() : [],
            'vendorChoices' => $query->vendorChoices($inspector, approvedOnly: $inspector === null),
            'csv' => route('installments.export', $exports),
            'report' => route('installments.report', $exports),
            'canAdd' => AdvanceAccess::allows('add'),
            'canEdit' => AdvanceAccess::allows('edit_installments'),
            'canExport' => AdvanceAccess::allows('advance_csv'),
        ]);
    }
}
