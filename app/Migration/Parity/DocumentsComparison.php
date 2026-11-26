<?php

namespace App\Migration\Parity;

use App\Queries\Documents\DocumentQuery;
use Illuminate\Support\Facades\DB;

/**
 * CI3 Document::get_vehicles (the document page of each category) and document_log_listing (papers issued out) vs
 * DocumentQuery. CI3's SQL is run as written, with the category bound.
 *
 * Known difference (DM3): a vehicle whose only rows were saved under another category shows those papers in Laravel
 * (CI3 shows it empty); counted apart as "row of another category".
 */
final class DocumentsComparison implements Comparison
{
    public function __construct(private readonly DocumentQuery $query)
    {
    }

    public function name(): string
    {
        return 'documents';
    }

    public function notes(): array
    {
        return ['Known difference: vehicles whose record is under another category show it (CI3: empty) — DM3.'];
    }

    public function run(): array
    {
        $results = [];
        $same = ['n' => 0, 'ok' => 0];
        $other = 0;
        foreach (array_keys($this->query->categories()) as $category) {
            $legacy = collect(DB::select(
                'SELECT v.vehicle_id, COALESCE(dt.rc_document, "") AS rc_document, COALESCE(dt.permit_document, "") AS permit_document,
                        COALESCE(dt.fitness_document, "") AS fitness_document, dt.id AS row_id
                 FROM vehicle v LEFT JOIN document_type dt ON v.vehicle_id = dt.vehicle_id AND v.vehicle_sub_type = dt.vehicle_sub_type
                 WHERE v.vehicle_sub_type = ? AND v.status = "1"', [$category],
            ))->groupBy('vehicle_id');
            $ours = collect($this->query->vehiclesForCategory($category))->keyBy('vehicle_id');

            $results[] = ['case' => "category {$category}: vehicles", 'legacy' => $legacy->count(), 'laravel' => $ours->count(),
                'match' => $legacy->keys()->map(fn ($k) => (int) $k)->sort()->values()->all() === $ours->keys()->sort()->values()->all()];

            foreach ($legacy as $vehicleId => $rows) {
                $mine = $ours[(int) $vehicleId] ?? null;
                if ($mine === null) {
                    continue;
                }
                if ($rows->every(fn ($r) => $r->row_id === null)) {
                    if ($mine->row_id !== null) {
                        $other++; // DM3

                        continue;
                    }
                }
                $same['n']++;
                // CI3 shows one of the vehicle's same-category rows (two only for duplicates); Laravel the newest of them.
                $same['ok'] += $rows->contains(fn ($r) => trim((string) $r->rc_document) === $mine->rc && trim((string) $r->permit_document) === $mine->permit
                    && trim((string) $r->fitness_document) === $mine->fitness) ? 1 : 0;
            }
        }
        $results[] = ['case' => 'papers per vehicle', 'legacy' => $same['n'], 'laravel' => $same['ok'], 'match' => $same['n'] === $same['ok']];
        $results[] = ['case' => 'row of another category (DM3)', 'legacy' => $other, 'laravel' => $other, 'match' => true];

        $legacyOut = collect(DB::select("SELECT DISTINCT vehicle_id FROM document_type WHERE rc_document='Issued' OR permit_document='Issued' OR fitness_document='Issued'"))
            ->pluck('vehicle_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $oursOut = collect($this->query->issuedOut())->pluck('vehicle_id')->unique()->sort()->values()->all();
        // Laravel lists only vehicles that still exist (joined to vehicle); CI3 shows "NA" for the others.
        $existing = DB::table('vehicle')->whereIn('vehicle_id', $legacyOut ?: [0])->pluck('vehicle_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $results[] = ['case' => 'papers issued out', 'legacy' => count($legacyOut), 'laravel' => count($oursOut), 'match' => $existing === $oursOut];

        return $results;
    }
}
