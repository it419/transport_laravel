<?php

namespace App\Livewire\Parking;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Parking\ParkingStatusQuery;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Is each vehicle at its parking place? (CI3 Vehicleparking::status_list + status_list_listing), with figures (VP11).
 * Staff who are not admins see their academies' vehicles only (H7, ParkingScope).
 */
#[Layout('layouts.app')]
#[Title('Vehicle parking status')]
class StatusPage extends Component
{
    use ReauthorizesOnUpdate;

    use WithPagination;

    public const PER_PAGE = 25;

    #[Url(as: 'category')]
    public ?int $categoryId = null;

    #[Url]
    public string $status = '';

    #[Url(as: 'q')]
    public string $search = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        self::authorizeStatus();
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    /** CI3 checks "vehicle_parking" for this page; its menu item carries "status_list". Either opens it (VP1). */
    public static function authorizeStatus(): void
    {
        abort_unless(self::canSeeStatus(), 403);
    }

    public static function canSeeStatus(): bool
    {
        return Gate::allows('menu', ['status_list', LocationList::GROUP]) || Gate::allows('menu', ['vehicle_parking', LocationList::GROUP]);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['categoryId', 'status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function render(ParkingStatusQuery $query)
    {
        $status = array_key_exists($this->status, ParkingStatusQuery::STATUSES) ? $this->status : null;
        $only = StaffAcademies::of(auth()->user());
        $all = $query->rows($this->categoryId, null, null, $this->search, $only);
        $rows = array_values(array_filter($all, fn ($r) => $status === null || $r->status === $status));
        $page = max(1, $this->getPage());
        $paginator = new LengthAwarePaginator(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($rows), self::PER_PAGE, $page, ['path' => route('parking.status')]);

        $tone = ['present' => 'place', 'away' => 'pick', 'stale' => 'near'];

        return view('livewire.parking.status-page', [
            'rows' => $paginator,
            'figures' => ParkingStatusQuery::figures($all),
            'statuses' => ParkingStatusQuery::STATUSES,
            'categories' => DB::table('category')->where('type', 1)->orderBy('id')->pluck('category_name', 'id')->all(),
            'points' => array_values(array_map(fn ($r) => ['lat' => $r->position[0], 'lng' => $r->position[1], 'label' => $r->rc_number.' · '.ParkingStatusQuery::STATUSES[$r->status][0], 'kind' => $tone[$r->status] ?? 'vehicle'],
                array_filter($paginator->items(), fn ($r) => $r->position !== null))),
            'latestGps' => DB::table('vehicle_parking_location_status')->max('updated_at'),
            'noAcademies' => $only === [],
        ]);
    }
}
