<?php

namespace App\Livewire\Parking;

use App\Auth\StaffAcademies;
use App\Queries\Parking\LastParkingQuery;
use App\Queries\Parking\ParkingAssignmentQuery;
use App\Queries\Parking\ParkingScope;
use App\Queries\Parking\ParkingStatusQuery;
use App\Support\Geo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One vehicle's parking: its places and GPS position on a map, its assignment and its latest reports (VP13). Only a
 * vehicle of the staff member's academies opens (H7, ParkingScope); any other is not found.
 */
#[Layout('layouts.app')]
class VehiclePage extends Component
{
    #[Locked]
    public int $vehicleId;

    public function mount(int $vehicle): void
    {
        StatusPage::authorizeStatus();
        abort_unless(ParkingScope::allowsVehicle($vehicle, StaffAcademies::of(auth()->user())), 404);
        $this->vehicleId = $vehicle;
    }

    public function render(ParkingStatusQuery $status, ParkingAssignmentQuery $assignments, LastParkingQuery $reports)
    {
        // Checked again on every render: the vehicle may have moved to another academy since the page opened.
        abort_unless(ParkingScope::allowsVehicle($this->vehicleId, StaffAcademies::of(auth()->user())), 404);
        $vehicle = DB::table('vehicle as v')->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')->leftJoin('academy as a', 'a.academy_id', '=', 'v.academy_id')
            ->where('v.vehicle_id', $this->vehicleId)->first(['v.vehicle_id', 'v.rc_number', 'v.maker_model', 'v.gps_installed', 'v.hold_type', 'v.vehicle_type', 'c.category_name', 'a.academy']);
        $now = $status->forVehicle($this->vehicleId); // null when the vehicle is on hold or not a trust vehicle
        $mine = $assignments->forVehicle($this->vehicleId);

        $canReports = Gate::allows('menu', ['last_parking_list', LocationList::GROUP]);
        $only = $canReports ? StaffAcademies::of(auth()->user()) : null;
        $recent = $canReports ? array_values(array_filter($reports->recentForVehicle($this->vehicleId), fn ($r) => $only === null || $reports->find($r->park_id, $only) !== null)) : [];

        $points = [];
        foreach ($mine as $assignment) {
            foreach ($assignment->places as $place) {
                if ($place->point) {
                    $points[$place->id] = ['lat' => $place->point[0], 'lng' => $place->point[1], 'label' => $place->location_name, 'kind' => 'place'];
                }
            }
        }
        foreach ($recent as $report) {
            if ($p = Geo::point($report->latitude, $report->longitude)) {
                $points['r'.$report->park_id] = ['lat' => $p[0], 'lng' => $p[1], 'label' => 'Reported '.Carbon::parse($report->added_date)->format('d-m-Y H:i'), 'kind' => 'report'];
            }
        }
        if ($now?->position) {
            $points['now'] = ['lat' => $now->position[0], 'lng' => $now->position[1], 'label' => $vehicle->rc_number.' now', 'kind' => 'vehicle'];
        }

        return view('livewire.parking.vehicle-page', [
            'vehicle' => $vehicle,
            'now' => $now,
            'assignments' => $mine,
            'recent' => $recent,
            'canReports' => $canReports,
            'canOpenReports' => Gate::allows('menu', ['last_parking_view', LocationList::GROUP]),
            'canAssign' => Gate::allows('menu', ['vehicle_parking', LocationList::GROUP]),
            'points' => array_values($points),
        ])->title('Parking · '.$vehicle->rc_number);
    }
}
