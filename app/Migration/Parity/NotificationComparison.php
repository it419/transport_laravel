<?php

namespace App\Migration\Parity;

use App\Queries\Notification\NotificationQuery;
use Illuminate\Support\Facades\DB;

/**
 * Notification Management (CI3 Notification::notification_listing and viewed_notification_listing) against
 * NotificationQuery: the listing (all notices, each role in use, a search with a word from the newest notice)
 * and, per notice, who viewed it. Lists are compared as sets of ids: CI3 orders by added_date alone, so notices added
 * at the same second may come in any order (Laravel adds the id). CI3's viewed list has a row per OK press; Laravel
 * lists each person once.
 */
final class NotificationComparison implements Comparison
{
    private const LEGACY = 'SELECT notification_id FROM notification WHERE 1=1';

    public function __construct(private readonly NotificationQuery $query) {}

    public function name(): string
    {
        return 'notifications';
    }

    public function notes(): array
    {
        return ['Known difference: CI3 lists a person once per OK pressed on a notice; Laravel once (viewed compared as sets).'];
    }

    public function run(): array
    {
        $ids = fn (array $rows) => array_map(fn ($r) => (int) $r->notification_id, $rows);
        $mine = fn (?int $role = null, string $search = '') => $this->query->listing($role, $search)->pluck('n.notification_id')->map(fn ($id) => (int) $id)->all();
        $asSet = fn (array $list) => collect($list)->sort()->values()->all();

        $all = $ids(DB::select(self::LEGACY.' ORDER BY added_date DESC'));
        $cases = [['case' => 'listing: all notices', 'legacy' => count($all), 'laravel' => count($mine()), 'match' => $asSet($all) === $asSet($mine())]];

        $legacyCount = $laravelCount = 0;
        $match = true;
        foreach (DB::table('notification')->distinct()->pluck('role_id')->map(fn ($r) => (int) $r) as $role) {
            $legacy = $ids(DB::select(self::LEGACY.' AND role_id = ? ORDER BY added_date DESC', [$role]));
            $laravel = $mine($role);
            $legacyCount += count($legacy);
            $laravelCount += count($laravel);
            $match = $match && $asSet($legacy) === $asSet($laravel);
        }
        $cases[] = ['case' => 'listing: per role', 'legacy' => $legacyCount, 'laravel' => $laravelCount, 'match' => $match];

        $word = (string) (collect(preg_split('/\s+/', (string) DB::table('notification')->orderByDesc('added_date')->value('description')))
            ->first(fn ($w) => mb_strlen($w) >= 4) ?? '');
        $legacy = $word === '' ? [] : $ids(DB::select(self::LEGACY.' AND description LIKE ? ORDER BY added_date DESC', ['%'.addcslashes($word, '\\%_').'%']));
        $laravel = $word === '' ? [] : $mine(null, $word);
        $cases[] = ['case' => 'listing: a search', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $asSet($legacy) === $asSet($laravel)];

        $legacyCount = $laravelCount = 0;
        $match = true;
        foreach (DB::table('display_notification')->distinct()->pluck('notification_id')->map(fn ($n) => (int) $n) as $notice) {
            $legacy = collect(DB::select('SELECT staff_id FROM display_notification WHERE notification_id = ? AND viewed = 1', [$notice]))
                ->pluck('staff_id')->map(fn ($s) => (int) $s)
                ->filter(fn ($s) => DB::table('staff')->where('staff_id', $s)->exists()) // CI3 prints "NA" for a deleted staff member
                ->unique()->sort()->values()->all();
            $laravel = $this->query->seen($notice)->pluck('staff_id')->map(fn ($s) => (int) $s)->sort()->values()->all();
            $legacyCount += count($legacy);
            $laravelCount += count($laravel);
            $match = $match && $legacy === $laravel;
        }
        $cases[] = ['case' => 'viewed: who saw each notice', 'legacy' => $legacyCount, 'laravel' => $laravelCount, 'match' => $match];

        return $cases;
    }
}
