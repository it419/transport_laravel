<?php

namespace App\Migration\Parity;

use App\Queries\Notice\NoticeQuery;
use Illuminate\Support\Facades\DB;

/**
 * Issue Notice listing (CI3 Issuenotice::issuenotice_listing) against NoticeQuery::listing: every active notice (an
 * admin's list), each academy's list as a non-admin of that academy sees it (CI3's staff_academy / vendor limit and
 * the CTS rule), and each month's list. Compared as sets of notice ids: CI3 repeats a notice once per academy row of
 * its staff member, Laravel lists it once.
 */
final class NoticeComparison implements Comparison
{
    private const LEGACY = 'SELECT DISTINCT i.notice_id FROM issuenotice i
        LEFT JOIN staff_academy sa ON i.staff_id = sa.staff_id
        LEFT JOIN staff s ON i.staff_id = s.staff_id
        LEFT JOIN vendor v ON i.vendor_id = v.vendor_id
        WHERE i.status = 1';

    public function __construct(private readonly NoticeQuery $query) {}

    public function name(): string
    {
        return 'notices';
    }

    public function notes(): array
    {
        return ['Known difference: CI3 lists a notice once per academy of its staff member; Laravel once (compared as sets).'];
    }

    public function run(): array
    {
        $ids = fn (array $rows) => self::sorted(array_map(fn ($r) => (int) $r->notice_id, $rows));
        $mine = fn (?array $allowed, array $filters = []) => self::sorted($this->query->listing($allowed, $filters)->pluck('i.notice_id')->map(fn ($id) => (int) $id)->all());

        $all = $ids(DB::select(self::LEGACY));
        $laravelAll = $mine(null);
        $cases = [['case' => 'all notices', 'legacy' => count($all), 'laravel' => count($laravelAll), 'match' => $all === $laravelAll]];

        $legacyCount = $laravelCount = 0;
        $match = true;
        $academies = DB::table('academy')->distinct()->pluck('academy_id')->map(fn ($id) => (int) $id)->all();
        foreach ($academies as $academy) {
            $legacy = $ids(DB::select(self::LEGACY.' AND (sa.academy_id IN (?) OR v.academy_id IN (?)) AND (s.role_id != 6 OR i.staff_type = \'Vendor\')', [$academy, $academy]));
            $laravel = $mine([$academy]);
            $legacyCount += count($legacy);
            $laravelCount += count($laravel);
            $match = $match && $legacy === $laravel;
        }
        $cases[] = ['case' => 'notices per academy', 'legacy' => $legacyCount, 'laravel' => $laravelCount, 'match' => $match];

        $legacyCount = $laravelCount = 0;
        $match = true;
        foreach (DB::select('SELECT DISTINCT YEAR(added_date) y, MONTH(added_date) m FROM issuenotice WHERE status = 1 AND added_date > \'1000-01-01\'') as $p) {
            $legacy = $ids(DB::select(self::LEGACY.' AND YEAR(i.added_date) = ? AND MONTH(i.added_date) = ?', [$p->y, $p->m]));
            $laravel = $mine(null, ['year' => (int) $p->y, 'month' => (int) $p->m]);
            $legacyCount += count($legacy);
            $laravelCount += count($laravel);
            $match = $match && $legacy === $laravel;
        }
        $cases[] = ['case' => 'notices per month', 'legacy' => $legacyCount, 'laravel' => $laravelCount, 'match' => $match];

        return $cases;
    }

    /** @param list<int> $ids */
    private static function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}
