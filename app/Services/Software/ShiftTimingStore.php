<?php

namespace App\Services\Software;

use Illuminate\Support\Facades\DB;

/**
 * Shift times per role and academy (legacy shift_timing; CI3 Software::add_shift_timing / get_shift_timings /
 * save_shift_timing). Attendance reads them; an empty time means no shift there.
 */
final class ShiftTimingStore
{
    /**
     * Every academy once (academy_id is not unique in the academy table: the first row's name is used), by name.
     *
     * @return list<array{id: int, name: string, active: bool}>
     */
    public function academies(): array
    {
        $byId = [];
        foreach (DB::table('academy')->orderBy('id')->get(['academy_id', 'academy', 'status']) as $row) {
            $id = (int) $row->academy_id;
            $byId[$id] ??= ['id' => $id, 'name' => trim((string) $row->academy), 'active' => false];
            $byId[$id]['active'] = $byId[$id]['active'] || (int) $row->status === 1;
        }
        $rows = array_values($byId);
        usort($rows, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);

        return $rows;
    }

    /**
     * What CI3 shows for a role: its active rows, as HH:MM (some rows hold HH:MM:SS).
     *
     * @return array<int, array{in: string, out: string}>
     */
    public function times(int $roleId): array
    {
        $times = [];
        foreach (DB::table('shift_timing')->where('role_id', $roleId)->where('status', 1)->orderBy('shift_id')->get() as $row) {
            $times[(int) $row->academy_id] ??= ['in' => self::hhmm($row->in_time), 'out' => self::hhmm($row->out_time)];
        }

        return $times;
    }

    /**
     * Writes only the academies whose times differ from what is shown now: an existing row (any status) is updated,
     * otherwise one is inserted, dated today and active as in CI3. A blank row is never inserted; clearing a shown
     * time stores '' (CI3 readers treat that as no shift). CI3 rewrote every row on each save.
     *
     * @param  array<int, array{in?: ?string, out?: ?string}>  $posted
     * @return int how many academies were written
     */
    public function save(int $roleId, array $posted): int
    {
        return DB::transaction(function () use ($roleId, $posted) {
            $current = $this->times($roleId);
            $written = 0;
            foreach ($posted as $academyId => $time) {
                $in = trim((string) ($time['in'] ?? ''));
                $out = trim((string) ($time['out'] ?? ''));
                $shown = $current[$academyId] ?? ['in' => '', 'out' => ''];
                if ($in === $shown['in'] && $out === $shown['out']) {
                    continue;
                }

                $values = ['in_time' => $in, 'out_time' => $out, 'added_date' => now()->toDateString(), 'status' => 1];
                $existing = DB::table('shift_timing')->where('role_id', $roleId)->where('academy_id', $academyId)->orderBy('shift_id')->value('shift_id');
                if ($existing !== null) {
                    DB::table('shift_timing')->where('shift_id', $existing)->update($values);
                } else {
                    DB::table('shift_timing')->insert(['role_id' => $roleId, 'academy_id' => (int) $academyId] + $values);
                }
                $written++;
            }

            return $written;
        });
    }

    private static function hhmm(?string $time): string
    {
        $time = trim((string) $time);

        return preg_match('/^(\d{2}:\d{2})(:\d{2})?$/', $time, $m) ? $m[1] : $time;
    }
}
