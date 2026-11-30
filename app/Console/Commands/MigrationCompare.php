<?php

namespace App\Console\Commands;

use App\Migration\Parity\AgencyComparison;
use App\Migration\Parity\Comparison;
use App\Migration\Parity\DocumentsComparison;
use App\Migration\Parity\FormatsListingComparison;
use App\Migration\Parity\GeneratorsComparison;
use App\Migration\Parity\FuelComparison;
use App\Migration\Parity\GpsComparison;
use App\Migration\Parity\InterviewListingComparison;
use App\Migration\Parity\LogsComparison;
use App\Migration\Parity\MaterialListingComparison;
use App\Migration\Parity\NoticeComparison;
use App\Migration\Parity\NotificationComparison;
use App\Migration\Parity\ParkingStatusComparison;
use App\Migration\Parity\RouteAssignComparison;
use App\Migration\Parity\RoutesComparison;
use App\Migration\Parity\BatteryComparison;
use App\Migration\Parity\ConductorComparison;
use App\Migration\Parity\DriverComparison;
use App\Migration\Parity\StoppagesComparison;
use App\Migration\Parity\SeatsComparison;
use App\Migration\Parity\ServiceDueComparison;
use App\Migration\Parity\SoftwareComparison;
use App\Migration\Parity\StaffVanComparison;
use App\Migration\Parity\StrikeListingComparison;
use App\Migration\Parity\TasksComparison;
use App\Migration\Parity\TelecallingComparison;
use App\Migration\Parity\ToursComparison;
use App\Migration\Parity\AssetsComparison;
use App\Migration\Parity\InstallmentsComparison;
use App\Migration\Parity\VendorComparison;
use Illuminate\Console\Command;

/** php artisan migration:compare <name>: CI3 SQL vs Laravel query on the configured database (spec §11.2). Read-only. */
class MigrationCompare extends Command
{
    protected $signature = 'migration:compare {comparison : One of: interview, formats, material, strike, service, parking, documents, logs}';

    protected $description = 'Compare a ported listing/report with the CI3 SQL on the current database';

    /** @var list<class-string<Comparison>> Add each ported module's comparison here. */
    private const COMPARISONS = [InterviewListingComparison::class, FormatsListingComparison::class, MaterialListingComparison::class, StrikeListingComparison::class, ServiceDueComparison::class, ParkingStatusComparison::class, DocumentsComparison::class, LogsComparison::class, SoftwareComparison::class, GpsComparison::class, RoutesComparison::class, ToursComparison::class, TelecallingComparison::class, FuelComparison::class, RouteAssignComparison::class, NoticeComparison::class, NotificationComparison::class, StaffVanComparison::class, TasksComparison::class, AgencyComparison::class, VendorComparison::class, InstallmentsComparison::class, AssetsComparison::class, GeneratorsComparison::class, SeatsComparison::class, BatteryComparison::class, ConductorComparison::class, DriverComparison::class, StoppagesComparison::class];

    /** @return list<Comparison> every registered comparison (also run by migration:check) */
    public static function comparisons(): array
    {
        return array_map(fn (string $class) => app($class), self::COMPARISONS);
    }

    public function handle(): int
    {
        $comparison = collect(self::comparisons())->first(fn (Comparison $c) => $c->name() === $this->argument('comparison'));

        if ($comparison === null) {
            $this->error('Unknown comparison "'.$this->argument('comparison').'".');

            return self::FAILURE;
        }

        $results = $comparison->run();
        $this->table(
            ['Case', 'CI3 rows', 'Laravel rows', 'Same rows and order'],
            array_map(fn (array $r) => [$r['case'], $r['legacy'], $r['laravel'], $r['match'] ? 'yes' : 'NO'], $results),
        );

        foreach ($comparison->notes() as $note) {
            $this->line($note);
        }

        $failed = count(array_filter($results, fn (array $r) => ! $r['match']));
        if ($failed > 0) {
            $this->error($failed.' of '.count($results).' cases differ.');

            return self::FAILURE;
        }

        $this->info('All '.count($results).' cases match.');

        return self::SUCCESS;
    }
}
