<?php

namespace App\Services\RouteAssign;

use App\Support\LegacyUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes to routes (CI3 Vehicleroute::vehicle_route_assign / vehicle_route_edit / delete_route_assignment). The
 * document goes to CI3's routes/documents folder with CI3's name (<unix time>.<ext>). Removing is soft (RA3): status 0,
 * the route's vehicles taken off and recorded, in one transaction.
 *
 * $fields: zone_id, academy_id, vehicle_sub_type, route_name, reason (or null), remarks (or null); validated.
 */
final class RouteRecords
{
    public const DOCUMENTS = 'routes/documents';

    public function __construct(private readonly LegacyUploads $uploads, private readonly RouteAssignments $assignments) {}

    public function create(array $fields, ?UploadedFile $document, int $staffId): int
    {
        $stored = $document ? $this->uploads->store($document, self::DOCUMENTS) : null;

        return $this->keepFileOnlyIfSaved($stored, fn () => (int) DB::table('routes')->insertGetId(self::columns($fields) + [
            'route_document' => $stored, 'status' => 1, 'created_by' => $staffId, 'created_at' => now()->format('Y-m-d H:i:s'),
        ]));
    }

    /** The creator is kept; a new document replaces the name, the old file stays (CI3 and old links). */
    public function update(int $id, array $fields, ?UploadedFile $document): void
    {
        $stored = $document ? $this->uploads->store($document, self::DOCUMENTS) : null;
        $this->keepFileOnlyIfSaved($stored, fn () => DB::table('routes')->where('id', $id)
            ->update(self::columns($fields) + ($stored !== null ? ['route_document' => $stored] : []) + ['updated_at' => now()->format('Y-m-d H:i:s')]));
    }

    public function remove(int $id, int $staffId, ?string $remarks): void
    {
        DB::transaction(function () use ($id, $staffId, $remarks) {
            DB::table('routes')->where('id', $id)->lockForUpdate()->first(['id']);
            foreach (DB::table('vehicle_route_assignments')->where('route_id', $id)->orderBy('id')->pluck('vehicle_id') as $vehicleId) {
                $this->assignments->takeOff($id, (int) $vehicleId, $staffId, $remarks);
            }
            DB::table('routes')->where('id', $id)->update(['status' => 0, 'updated_at' => now()->format('Y-m-d H:i:s')]);
            $this->assignments->history($id, 'removed', null, null, $remarks, $staffId);
        });
    }

    private static function columns(array $f): array
    {
        $text = fn (?string $v) => trim((string) $v) === '' ? null : trim((string) $v);

        return [
            'zone_id' => (int) $f['zone_id'], 'academy_id' => (int) $f['academy_id'], 'vehicle_sub_type' => (int) $f['vehicle_sub_type'],
            'route_name' => trim($f['route_name']), 'reason' => $text($f['reason'] ?? null), 'remarks' => $text($f['remarks'] ?? null),
        ];
    }

    private function keepFileOnlyIfSaved(?string $stored, callable $write): mixed
    {
        try {
            return $write();
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->delete(self::DOCUMENTS, $stored);
            }

            throw $e;
        }
    }
}
