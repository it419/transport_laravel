<?php

namespace App\Livewire\Vendor;

use App\Auth\StaffAcademies;
use App\Queries\Vendor\VendorQuery;
use App\Rules\StorableText;
use App\Services\Vendor\Vendors;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The vendor list (CI3 Vendor::vendor + vendor_listing): active vendors of the user's academies, newest first; filters
 * academy, assigned, approval and keyword; Discontinue with remarks for CI3's three office roles (VN3). Menu group 7.
 */
#[Layout('layouts.app')]
#[Title('Vendors')]
class VendorList extends Component
{
    use WithPagination;

    public const GROUP = 7;

    /** CI3 vendor_listing showed Discontinue to these roles only (no menu slug). */
    public const DISCONTINUE_ROLES = ['admin', 'office_staff_type_2', 'office_assistant'];

    #[Url]
    public ?int $academy = null;

    /** '' all, '1' assigned, '0' not assigned */
    #[Url]
    public string $assigned = '';

    /** '' all, '1' approved, '0' not approved */
    #[Url]
    public string $approval = '';

    #[Url(as: 'q')]
    public string $keyword = '';

    #[Locked]
    public ?int $pendingId = null;

    public string $remarks = '';

    public static function allows(string $slug): bool
    {
        return Gate::allows('menu', [$slug, self::GROUP]);
    }

    public static function mayDiscontinue(): bool
    {
        return in_array(auth()->user()->legacyRole(), self::DISCONTINUE_ROLES, true);
    }

    public function mount(): void
    {
        Gate::authorize('menu', ['vendor', self::GROUP]);
    }

    public function updated(string $name): void
    {
        if ($name !== 'remarks') {
            $this->resetPage();
        }
    }

    /** @return array{academy: ?int, assigned: ?int, approval: ?int} the filters that apply (shared with the CSV) */
    public static function filters(array $input, VendorQuery $query, ?array $allowed): array
    {
        $int = fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : null;
        $flag = fn ($v) => is_string($v) && in_array($v, ['0', '1'], true) ? (int) $v : (is_int($v) && in_array($v, [0, 1], true) ? $v : null);
        $academy = $int($input['academy'] ?? null);

        return [
            'academy' => $academy !== null && isset($query->academyChoices($allowed)[$academy]) ? $academy : null,
            'assigned' => $flag($input['assigned'] ?? null),
            'approval' => $flag($input['approval'] ?? null),
        ];
    }

    public function confirmDiscontinue(int $id, VendorQuery $query): void
    {
        Gate::authorize('menu', ['vendor', self::GROUP]);
        abort_unless(self::mayDiscontinue(), 403);
        $vendor = $query->find($id, StaffAcademies::of(auth()->user())) ?? abort(404);
        abort_unless((string) $vendor->status === '1', 404);
        $this->pendingId = $id;
        $this->remarks = '';
        $this->resetErrorBag();
        $this->dispatch('open-modal', 'vendor-discontinue');
    }

    public function discontinue(Vendors $vendors, VendorQuery $query): void
    {
        Gate::authorize('menu', ['vendor', self::GROUP]);
        abort_unless(self::mayDiscontinue(), 403);
        $vendor = $query->find($this->pendingId ?? abort(404), StaffAcademies::of(auth()->user())) ?? abort(404);
        abort_unless((string) $vendor->status === '1', 404); // discontinued meanwhile (review)
        $this->validate(['remarks' => ['nullable', 'string', 'max:111', new StorableText]]);
        try {
            $vendors->discontinue($this->pendingId, $this->remarks);
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('close-modal', 'vendor-discontinue');
        $this->dispatch('toast', message: 'Vendor discontinued. It is now on the discontinued list.', tone: 'success');
    }

    public function render(VendorQuery $query)
    {
        Gate::authorize('menu', ['vendor', self::GROUP]);
        $allowed = StaffAcademies::of(auth()->user());
        $filters = self::filters(['academy' => $this->academy, 'assigned' => $this->assigned, 'approval' => $this->approval], $query, $allowed);
        $rows = $query->listing($allowed, $filters['academy'], $filters['assigned'], $filters['approval'], $this->keyword)->paginate(VendorQuery::PER_PAGE);
        $csv = array_filter(['academy' => $filters['academy'], 'approval' => $filters['approval']], fn ($v) => $v !== null);
        $pending = $this->pendingId ? $query->find($this->pendingId, $allowed) : null;

        return view('livewire.vendor.vendor-list', [
            'rows' => $rows,
            'names' => $query->names($rows->items()),
            'academies' => $query->academyChoices($allowed),
            'filtered' => array_filter($filters, fn ($v) => $v !== null) !== [] || trim($this->keyword) !== '',
            'csv' => route('vendor.export', $csv),
            'pending' => $pending,
            'pendingVehicles' => $pending ? count(VendorQuery::vehicleIds($pending->assigned_vehicle)) : 0,
            'canAdd' => self::allows('add_vendor'),
            'canEdit' => self::allows('edit_vendor'),
            'canView' => self::allows('view_vendor'),
            'canAssign' => self::allows('assign_vendor'),
            'canExport' => self::allows('download_vendor'),
            'canSeeDiscontinued' => self::allows('discontinued_vendor'),
            'canDiscontinue' => self::mayDiscontinue(),
        ]);
    }
}
