<?php

namespace App\Livewire\Parking;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Parking\LastParkingQuery;
use App\Queries\Parking\ParkingAssignmentQuery;
use App\Queries\Parking\ParkingLocationQuery;
use App\Rules\StorableText;
use App\Services\Parking\LastParkingReports;
use App\Support\Geo;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One last-parking report: photo, details, map, and the decision (CI3 Parkinglocation::last_parking_view + approve/reject). */
#[Layout('layouts.app')]
class ReportShow extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public int $reportId;

    public string $remarks = '';

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', ['last_parking_view', LocationList::GROUP]);
    }

    public function mount(LastParkingQuery $query, int $report): void
    {
        $this->authorizeAccess();
        $row = $query->find($report, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->reportId = $row->park_id;
        $this->remarks = (string) ($row->remarks ?? '');
    }

    public function approve(LastParkingReports $reports, LastParkingQuery $query): void
    {
        $this->decide('approve', $reports, $query);
    }

    public function reject(LastParkingReports $reports, LastParkingQuery $query): void
    {
        $this->decide('reject', $reports, $query);
    }

    public function archive(LastParkingReports $reports, LastParkingQuery $query)
    {
        $this->authorizeReport($query);
        try {
            $reports->archive($this->reportId);
        } catch (RecordNotFoundException) {
            // Archived meanwhile.
        }

        return redirect()->route('parking.reports.index')->with('toast', ['message' => 'Report moved to the archive.', 'tone' => 'success']);
    }

    private function decide(string $action, LastParkingReports $reports, LastParkingQuery $query): void
    {
        $this->authorizeReport($query);
        $this->validate(['remarks' => ['nullable', 'string', 'max:1000', new StorableText]]);
        try {
            $reports->{$action}($this->reportId, (int) auth()->id(), $this->remarks);
        } catch (RecordNotFoundException) {
            $this->dispatch('toast', message: 'This report was archived meanwhile; it can no longer be decided.', tone: 'info');

            return;
        }
        $this->dispatch('toast', message: $action === 'approve' ? 'Report approved.' : 'Report rejected.', tone: 'success');
    }

    private function authorizeReport(LastParkingQuery $query): void
    {
        Gate::authorize('menu', ['last_parking_view', LocationList::GROUP]);
        $query->find($this->reportId, StaffAcademies::of(auth()->user())) ?? abort(404);
    }

    public function render(LastParkingQuery $query, ParkingAssignmentQuery $assignments, ParkingLocationQuery $locations)
    {
        $report = $query->find($this->reportId, StaffAcademies::of(auth()->user())) ?? abort(404);
        $point = Geo::point($report->latitude, $report->longitude);

        $places = [];
        foreach ($assignments->forVehicle($report->vehicle_id) as $assignment) {
            foreach ($assignment->places as $place) {
                $places[$place->id] = $place;
            }
        }
        $nearestAssigned = null;
        foreach ($places as $place) {
            if ($point && $place->point) {
                $m = Geo::metres($point[0], $point[1], $place->point[0], $place->point[1]);
                if ($nearestAssigned === null || $m < $nearestAssigned['metres']) {
                    $nearestAssigned = ['place' => $place, 'metres' => $m];
                }
            }
        }

        $points = array_values(array_map(fn ($p) => ['lat' => $p->point[0], 'lng' => $p->point[1], 'label' => $p->location_name, 'kind' => 'place'], array_filter($places, fn ($p) => $p->point !== null)));
        if ($point) {
            $points[] = ['lat' => $point[0], 'lng' => $point[1], 'label' => 'Reported here', 'kind' => 'report'];
        }

        return view('livewire.parking.report-show', [
            'report' => $report,
            'point' => $point,
            'places' => array_values($places),
            'nearestAssigned' => $nearestAssigned,
            'nearbySaved' => $point ? array_slice($locations->near($point[0], $point[1], ParkingLocationQuery::NEAR_METRES), 0, 3) : [],
            'points' => $points,
        ])->title('Last-parking report · '.($report->rc_number ?? $report->park_id));
    }
}
