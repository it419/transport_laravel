<?php

namespace App\Migration\Parity;

use App\Queries\Tour\TourQuery;
use Illuminate\Support\Facades\DB;

/**
 * Special Tour against CI3's own SQL (as an admin, so without the staff limit):
 *  - listing (Specialtour::tour_listing): all active tours, each academy, each month entered (CI3 bound the month at
 *    day 31; Laravel at the month's real last day);
 *  - CSV rows (csv_download): every column, with CI3's per-row lookups of academy (getAcademyById: active row first),
 *    tour type and bank ('NA' when missing).
 */
final class ToursComparison implements Comparison
{
    public function __construct(private readonly TourQuery $query) {}

    public function name(): string
    {
        return 'tours';
    }

    public function notes(): array
    {
        return [
            'Known difference: tours entered on the same day are listed newest id first in Laravel; CI3 leaves their order to MySQL (compared by day).',
            'Not compared: CI3 applied no staff limit to the CSV and PDF; Laravel limits them like the list (security, ST5).',
        ];
    }

    public function run(): array
    {
        $ci3 = fn (string $where, array $bindings) => array_map(fn ($r) => [(int) $r->tour_id, (string) $r->added_date],
            // safe-sql: $where is one of the fixed strings below; values are bound.
            DB::select('SELECT tour_id, added_date FROM tour WHERE status=1'.$where.' ORDER BY added_date DESC', $bindings));
        $laravel = fn (?int $academy, ?int $year, ?int $month) => $this->query->listing(null, $academy, $year, $month, '')->get(['t.tour_id', 't.added_date'])
            ->map(fn ($r) => [(int) $r->tour_id, (string) $r->added_date])->all();

        $cases = [];
        $legacy = $ci3('', []);
        $mine = $laravel(null, null, null);
        $cases[] = ['case' => 'listing: all tours', 'legacy' => count($legacy), 'laravel' => count($mine), 'match' => DayOrder::same($legacy, $mine)];

        $match = true;
        $academies = array_map('intval', DB::table('tour')->where('status', 1)->distinct()->orderBy('academy_id')->pluck('academy_id')->all());
        foreach ($academies as $academyId) {
            $match = $match && DayOrder::same($ci3(' AND academy_id = ?', [$academyId]), $laravel($academyId, null, null));
        }
        $cases[] = ['case' => 'listing: per academy', 'legacy' => count($academies), 'laravel' => count($academies), 'match' => $match];

        $match = true;
        $months = DB::table('tour')->where('status', 1)->selectRaw("DISTINCT DATE_FORMAT(added_date, '%Y-%m') AS ym")->orderBy('ym')->pluck('ym')->all();
        foreach ($months as $ym) {
            [$year, $month] = array_map('intval', explode('-', (string) $ym));
            $match = $match && DayOrder::same($ci3(' AND added_date BETWEEN ? AND ?', [$ym.'-01', $ym.'-31']), $laravel(null, $year, $month));
        }
        $cases[] = ['case' => 'listing: per month entered', 'legacy' => count($months), 'laravel' => count($months), 'match' => $match];

        // CSV rows: CI3's per-row lookups, keyed by tour id (order compared above).
        $legacyRows = [];
        foreach (DB::select('SELECT * FROM tour WHERE status=1 ORDER BY added_date DESC, tour_id DESC') as $r) {
            $academy = (int) $r->academy_id !== 0 ? DB::selectOne('SELECT academy FROM academy WHERE academy_id = ? ORDER BY status = 1 DESC, id ASC LIMIT 1', [(int) $r->academy_id]) : null;
            $type = DB::selectOne('SELECT tour_type FROM tour_type WHERE type_id = ?', [$r->type_id]);
            $bank = DB::selectOne('SELECT bank_name FROM banks WHERE id = ?', [$r->vendor_bank_id]);
            $legacyRows[] = [$academy ? (string) $academy->academy : 'NA', (string) $r->from_tour, (string) $r->to_tour, $type ? (string) $type->tour_type : 'NA',
                (string) $r->from_date, (string) $r->to_date, (string) $r->vehicle_no, (string) $r->distance, (string) $r->seat_capacity, (string) $r->vendor,
                (string) $r->vendor_contact, $bank ? (string) $bank->bank_name : 'NA', (string) $r->vendor_account, (string) $r->vendor_ifsc, (string) $r->vendor_branch,
                (string) $r->amount, (string) $r->added_date, (int) $r->approved === 1 ? 'Approved' : 'Not Approved'];
        }
        $laravelRows = $this->query->exportRows(null, null, null, null);
        $cases[] = ['case' => 'CSV rows', 'legacy' => count($legacyRows), 'laravel' => count($laravelRows), 'match' => $legacyRows === $laravelRows];

        return $cases;
    }
}
