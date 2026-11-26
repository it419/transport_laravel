<?php

namespace App\Shell;

use App\Auth\StaffAcademies;
use App\Livewire\Installments\AdvanceAccess;
use App\Models\Staff;
use App\Queries\Agency\AgencyQuery;
use App\Queries\Documents\DocumentQuery;
use App\Queries\Fuel\FuelQuery;
use App\Queries\Installments\AdvanceQuery;
use App\Queries\Parking\LastParkingQuery;
use App\Queries\RouteAssign\RouteAssignQuery;
use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use App\Queries\Strike\StrikeSettlementQuery;
use App\Queries\Task\TaskQuery;
use App\Queries\Telecalling\CallQuery;
use App\Queries\Tour\TourQuery;
use App\Queries\Vendor\VendorQuery;
use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsReport;
use App\Services\Gps\GpsScope;
use App\Services\Notification\BulkMessages;
use App\Services\Software\AcademyDevices;
use App\Services\Task\TaskAccess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One live figure per management block (spec §4), keyed by the CI3 menu path of the page it links to: a figure shows
 * only when that page is in the user's block (so the user may open it). Figures follow the page's own limits
 * (academies). Cached per user for five minutes; a failing figure is logged and left out. Add a module's figure here
 * when it is ported.
 */
final class ManagementFigures
{
    public const CACHE_SECONDS = 300;

    /** @return array<string, callable(Staff): array{value: int, label: string, url: string}> CI3 path => figure */
    private function registry(): array
    {
        return [
            'parkinglocation/last_parking_list' => fn (Staff $u) => [
                'value' => app(LastParkingQuery::class)->pendingCount(StaffAcademies::of($u)),
                'label' => 'reports to approve',
                'url' => route('parking.reports.index', ['state' => 'pending']),
            ],
            'serviceschedule/due_list/service' => fn (Staff $u) => [
                'value' => app(ServiceScheduleQuery::class)->overdueCounts(null, StaffAcademies::of($u))['service'],
                'label' => 'overdue for service',
                'url' => route('service.due', ['type' => 'service', 'due' => 'overdue']),
            ],
            'strikesettlement/strike_settlement' => fn (Staff $u) => [
                'value' => app(StrikeSettlementQuery::class)->pendingCount(StaffAcademies::of($u)),
                'label' => 'strikes pending',
                'url' => route('strike.index', ['status' => 'pending']),
            ],
            'vehicleroute/vehicle_route_listing' => fn (Staff $u) => [
                'value' => app(RouteAssignQuery::class)->withoutVehicleCount(StaffAcademies::of($u)),
                'label' => 'routes without a vehicle',
                'url' => route('routeassign.index', ['vehicle' => 'without']),
            ],
            'petrolstation/issue_fuel' => fn (Staff $u) => [
                'value' => (int) round(app(FuelQuery::class)->issuedThisMonth(StaffAcademies::of($u))),
                'label' => 'litres issued this month',
                'url' => route('fuel.consumption'),
            ],
            'telecalling/telecalling' => fn (Staff $u) => [
                'value' => app(CallQuery::class)->openCount(StaffAcademies::of($u)),
                'label' => 'open calls',
                'url' => route('telecalling.index', ['state' => 'open']),
            ],
            'specialtour/tour' => fn (Staff $u) => [
                'value' => app(TourQuery::class)->waitingCount(StaffAcademies::of($u)),
                'label' => 'tours waiting for approval',
                'url' => route('tour.index', ['approval' => 'waiting']),
            ],
            'document/document_log' => fn (Staff $u) => [
                'value' => collect(app(DocumentQuery::class)->issuedOut(academies: StaffAcademies::of($u)))->pluck('vehicle_id')->unique()->count(), // entries are objects
                'label' => 'vehicles with papers out',
                'url' => route('documents.issued'),
            ],
            // Admins have the bulk log (an admin-only page), so they see what is still sending; others the live notices.
            'notification/bulkmessage_log' => fn (Staff $u) => [
                'value' => count(app(BulkMessages::class)->unfinished()),
                'label' => 'bulk messages still sending',
                'url' => route('notification.bulk.log'),
            ],
            'vendor/vendor' => fn (Staff $u) => [
                'value' => app(VendorQuery::class)->waitingCount(StaffAcademies::of($u)),
                'label' => 'vendors waiting for approval',
                'url' => route('vendor.index', ['approval' => '0']),
            ],
            'installments/index' => fn (Staff $u) => [
                'value' => app(AdvanceQuery::class)->waitingCount(AdvanceAccess::inspector($u)),
                'label' => 'advances waiting for approval',
                'url' => route('installments.index', ['waiting' => 1]),
            ],
            'agency/agency' => fn (Staff $u) => [
                'value' => app(AgencyQuery::class)->waitingCount(),
                'label' => 'agencies waiting for approval',
                'url' => route('agency.index', ['approval' => '0']),
            ],
            // As the list: managers every task, others their own (inspectors also their CTS's).
            'task/index' => function (Staff $u) {
                $scope = app(TaskAccess::class)->listScope($u);

                return [
                    'value' => $scope === false ? 0 : app(TaskQuery::class)->waitingForDecision($scope),
                    'label' => 'tasks waiting for a decision',
                    'url' => route('task.index'),
                ];
            },
            'notification/notification' => fn (Staff $u) => [
                'value' => DB::table('notification')->where('status', 1)->count(),
                'label' => 'notices switched on',
                'url' => route('notification.index'),
            ],
            'livemap/gps_report' => function (Staff $u) {
                $devices = app(GpsDevices::class);
                if ($devices->unreadable()) { // every vehicle would count as not reporting: leave the figure out
                    throw new \RuntimeException('The GPS database could not be read.');
                }
                $rows = app(GpsReport::class)->rows(GpsScope::for($u), now(), withBills: false);

                return [
                    'value' => count(array_filter($rows, fn (array $r) => in_array($r['status'], GpsReport::NOT_REPORTING, true))),
                    'label' => 'GPS vehicles not reporting today',
                    'url' => route('gps.report', ['status' => 'not_reporting']),
                ];
            },
            'software/academy_devices' => function (Staff $u) {
                $devices = app(AcademyDevices::class);
                if ($devices->unreadable()) { // every academy would count as having no device: leave the figure out
                    throw new \RuntimeException('The biometric database could not be read.');
                }

                return [
                    'value' => $devices->counts($devices->academies())['none'],
                    'label' => 'academies with no device',
                    'url' => route('software.devices', ['show' => 'none']),
                ];
            },
        ];
    }

    /** @return array{value: int, label: string, url: string}|null */
    public function for(Staff $user, array $management): ?array
    {
        $paths = array_column($management['pages'], 'path');
        foreach ($this->registry() as $path => $figure) {
            if (in_array($path, $paths, true)) {
                return $figure($user);
            }
        }

        return null;
    }

    /** @return array<string, array{value: int, label: string, url: string}> management key => figure */
    public function forAll(Staff $user, array $areas): array
    {
        return Cache::remember('shell-figures:'.$user->getAuthIdentifier(), self::CACHE_SECONDS, function () use ($user, $areas) {
            $figures = [];
            foreach ($areas as $area) {
                foreach ($area['managements'] as $management) {
                    try {
                        if (($figure = $this->for($user, $management)) !== null) {
                            $figures[$management['key']] = $figure;
                        }
                    } catch (Throwable $e) {
                        Log::warning('Management figure failed', ['management' => $management['label'], 'error' => $e->getMessage()]);
                    }
                }
            }

            return $figures;
        });
    }
}
