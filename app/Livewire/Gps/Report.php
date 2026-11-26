<?php

namespace App\Livewire\Gps;

use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsReport;
use App\Services\Gps\GpsScope;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** GPS Report (live CI3 Livemap::gps_report): every active Trust Owned vehicle with its GPS status. */
#[Layout('layouts.app')]
#[Title('GPS report')]
class Report extends Component
{
    #[Url]
    public ?int $zone = null;

    #[Url]
    public ?int $academy = null;

    #[Url(as: 'sub_type')]
    public ?int $subType = null;

    #[Url]
    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('menu', 'gps_report');
    }

    /** @return array{zone: ?int, academy: ?int, sub_type: ?int, status: string} */
    public static function filters(?int $zone, ?int $academy, ?int $subType, string $status): array
    {
        $valid = isset(GpsReport::STATUSES[$status]) || $status === 'not_reporting';

        return ['zone' => $zone ?: null, 'academy' => $academy ?: null, 'sub_type' => $subType ?: null, 'status' => $valid ? $status : ''];
    }

    /** CI3 gps_report_match: zone, academy and sub type always; the status only when asked. */
    public static function matches(array $row, array $filters, bool $withStatus): bool
    {
        return (! $filters['zone'] || $row['zone_id'] === $filters['zone'])
            && (! $filters['academy'] || $row['academy_id'] === $filters['academy'])
            && (! $filters['sub_type'] || $row['sub_type_id'] === $filters['sub_type'])
            && (! $withStatus || $filters['status'] === ''
                || ($filters['status'] === 'not_reporting' ? in_array($row['status'], GpsReport::NOT_REPORTING, true) : $row['status'] === $filters['status']));
    }

    public function render(GpsReport $report, GpsDevices $devices)
    {
        Gate::authorize('menu', 'gps_report'); // every re-render too (review)
        $scope = GpsScope::for(auth()->user());
        $filters = self::filters($this->zone, $this->academy, $this->subType, $this->status);
        $all = $report->rows($scope, now());

        // Counts follow zone/academy/sub type but not the status filter (CI3), so the cards always show the whole picture.
        $counts = array_fill_keys(array_keys(GpsReport::STATUSES), 0);
        $rows = $zones = $academies = $subTypes = [];
        foreach ($all as $row) {
            $row['zone_id'] && $zones[$row['zone_id']] = $row['zone'];
            $row['academy_id'] && $academies[$row['academy_id']] = $row['academy'];
            $row['sub_type_id'] && $subTypes[$row['sub_type_id']] = $row['sub_type'];
            if (self::matches($row, $filters, false)) {
                $counts[$row['status']]++;
                if (self::matches($row, $filters, true)) {
                    $rows[] = $row;
                }
            }
        }
        asort($zones);
        asort($academies);
        asort($subTypes);

        return view('livewire.gps.report', [
            'rows' => $rows,
            'counts' => $counts,
            'zones' => $zones,
            'academies' => $academies,
            'subTypes' => $subTypes,
            'noScope' => $scope->none(),
            'unreadable' => $devices->unreadable(),
            'unmatched' => $scope->all ? $report->unmatched() : null,
            'canLive' => Gate::allows('menu', 'live'),
            'canBill' => Gate::allows('menu', 'view_trust_vehicle'),
            'csvUrl' => route('gps.report.csv', array_filter(['zone' => $filters['zone'], 'academy' => $filters['academy'], 'sub_type' => $filters['sub_type'], 'status' => $filters['status'] ?: null])),
        ]);
    }
}
