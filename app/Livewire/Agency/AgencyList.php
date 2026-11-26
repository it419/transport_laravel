<?php

namespace App\Livewire\Agency;

use App\Queries\Agency\AgencyQuery;
use App\Services\Agency\Agencies;
use App\Services\Agency\AgencyRefused;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The agency list (CI3 Agency::agency + agency_listing): every agency newest first, filters type, approval and keyword;
 * Approve after a confirm dialog (AG1), Delete of an unapproved, unused agency after a confirm dialog (AG2). Menu group 6.
 */
#[Layout('layouts.app')]
#[Title('Agencies')]
class AgencyList extends Component
{
    use WithPagination;

    public const GROUP = 6;

    #[Url]
    public ?int $type = null;

    /** '' every agency, '1' approved, '0' not approved */
    #[Url]
    public string $approval = '';

    #[Url(as: 'q')]
    public string $keyword = '';

    #[Locked]
    public ?int $pendingApprove = null;

    #[Locked]
    public ?int $pendingDelete = null;

    public static function allows(string $slug): bool
    {
        return Gate::allows('menu', [$slug, self::GROUP]);
    }

    public function mount(): void
    {
        Gate::authorize('menu', ['agency', self::GROUP]);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /** @return array{type: ?int, approval: ?int} the filters that apply (values outside the options are ignored; shared with the CSV) */
    public static function filters(array $input, AgencyQuery $query): array
    {
        $type = $input['type'] ?? null;
        $type = is_int($type) || (is_string($type) && ctype_digit($type)) ? (int) $type : null;
        $approval = is_string($input['approval'] ?? null) ? $input['approval'] : ''; // ?approval[]=1 is ignored, not an error (review)

        return [
            'type' => $type !== null && isset($query->typeChoices()[$type]) ? $type : null,
            'approval' => in_array($approval, ['0', '1'], true) ? (int) $approval : null,
        ];
    }

    public function confirmApprove(int $id, AgencyQuery $query): void
    {
        Gate::authorize('menu', ['verify_agency', self::GROUP]);
        $agency = $query->find($id) ?? abort(404);
        abort_unless((int) $agency->agency_approval_status !== 1, 403);
        $this->pendingApprove = $id;
        $this->dispatch('open-modal', 'agency-approve');
    }

    public function approve(Agencies $agencies): void
    {
        Gate::authorize('menu', ['verify_agency', self::GROUP]);
        try {
            $agencies->setApproval($this->pendingApprove ?? abort(404), true);
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingApprove = null;
        $this->dispatch('toast', message: 'Agency approved.', tone: 'success');
    }

    public function confirmDelete(int $id, AgencyQuery $query): void
    {
        Gate::authorize('menu', ['delete_agency', self::GROUP]);
        $agency = $query->find($id) ?? abort(404);
        abort_unless((int) $agency->agency_approval_status === 0, 403); // CI3 offered delete only before approval
        $this->pendingDelete = $id;
        $this->dispatch('open-modal', 'agency-delete');
    }

    public function delete(Agencies $agencies): void
    {
        Gate::authorize('menu', ['delete_agency', self::GROUP]);
        try {
            $agencies->delete($this->pendingDelete ?? abort(404));
        } catch (AgencyRefused $e) {
            $this->pendingDelete = null;
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingDelete = null;
        $this->dispatch('toast', message: 'Agency deleted.', tone: 'success');
    }

    public function render(AgencyQuery $query)
    {
        Gate::authorize('menu', ['agency', self::GROUP]);
        $filters = self::filters(['type' => $this->type, 'approval' => $this->approval], $query);
        $exportQuery = array_filter($filters, fn ($v) => $v !== null);

        return view('livewire.agency.agency-list', [
            'rows' => $query->listing($filters['type'], $filters['approval'], $this->keyword)->paginate(AgencyQuery::PER_PAGE),
            'types' => $query->typeChoices(),
            'filtered' => $exportQuery !== [] || trim($this->keyword) !== '',
            'csv' => route('agency.export', $exportQuery),
            'approving' => $this->pendingApprove ? $query->find($this->pendingApprove) : null,
            'deleting' => $this->pendingDelete ? $query->find($this->pendingDelete) : null,
            'canAdd' => self::allows('add_agency'),
            'canEdit' => self::allows('add_agency') || self::allows('edit_agency'),
            'canView' => self::allows('view_agency'),
            'canApprove' => self::allows('verify_agency'),
            'canDelete' => self::allows('delete_agency'),
        ]);
    }
}
