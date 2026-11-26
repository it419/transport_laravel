<?php

namespace App\Services\Maps;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Students on the stops of a route (students_route_apk.students, a JSON list the app reads): CI3
 * Student::add_student_to_stop_ajax / delete_student_from_stop_ajax. New entries use CI3's form
 * [adm_no, students.id, academy_id, students.student_id]; older entries may be {student_name, adm_no, dist, id}.
 */
final class RouteStudents
{
    /** students_route_apk.students is a varchar(3100); a longer list would be cut off silently (non-strict MySQL). */
    public const MAX_LENGTH = 3100;

    /** @throws InvalidArgumentException with a message for the user (field "student") */
    public function add(int $stRtId, object $student): int
    {
        return DB::transaction(function () use ($stRtId, $student) {
            if (trim((string) $student->adm_no) === '') {
                throw new InvalidArgumentException('This student has no admission number, so they cannot be put on a stop.');
            }
            $list = $this->students($stRtId, lock: true);
            foreach ($list as $entry) {
                if (self::admNo($entry) !== '' && strcasecmp(self::admNo($entry), trim((string) $student->adm_no)) === 0) {
                    throw new InvalidArgumentException('This student is already on this stop.');
                }
            }
            $list[] = [(string) $student->adm_no, (int) $student->id, (int) $student->academy_id, (int) $student->student_id];
            if (strlen((string) json_encode($list)) > self::MAX_LENGTH) {
                throw new InvalidArgumentException('This stop has too many students to add another (the old system keeps at most '.self::MAX_LENGTH.' characters).');
            }
            DB::table('students_route_apk')->where('st_rt_id', $stRtId)->update(['students' => json_encode($list)]);

            return count($list);
        });
    }

    /**
     * Removes the student with this admission number from the first stop of the route that has them. When they were
     * the stop's only student the stop row is deleted, as CI3 does.
     *
     * @return array{st_rt_id: int, remaining: int}|null null when no stop of the route has them
     */
    public function remove(int $routeId, string $admNo): ?array
    {
        $admNo = trim($admNo);

        return DB::transaction(function () use ($routeId, $admNo) {
            foreach (DB::table('students_route_apk')->where('route_id', $routeId)->orderBy('st_rt_id')->lockForUpdate()->get(['st_rt_id', 'students']) as $stop) {
                $list = is_array($l = json_decode((string) $stop->students, true)) ? $l : [];
                $kept = array_values(array_filter($list, fn ($entry) => strcasecmp(self::admNo($entry), $admNo) !== 0));
                if (count($kept) === count($list)) {
                    continue;
                }
                if ($kept === []) {
                    DB::table('students_route_apk')->where('st_rt_id', $stop->st_rt_id)->delete();
                } else {
                    DB::table('students_route_apk')->where('st_rt_id', $stop->st_rt_id)->update(['students' => json_encode($kept)]);
                }

                return ['st_rt_id' => (int) $stop->st_rt_id, 'remaining' => count($kept)];
            }

            return null;
        });
    }

    /** @throws InvalidArgumentException when the stored list is not empty and cannot be read (CI3 refused too) */
    private function students(int $stRtId, bool $lock = false): array
    {
        $raw = trim((string) DB::table('students_route_apk')->where('st_rt_id', $stRtId)->when($lock, fn ($q) => $q->lockForUpdate())->value('students'));
        if ($raw === '' || $raw === 'null') {
            return [];
        }
        $list = json_decode($raw, true);
        if (! is_array($list)) {
            throw new InvalidArgumentException('The student list of this stop cannot be read (it was cut off or damaged); fix it in the old system before adding students.');
        }

        return $list;
    }

    private static function admNo(mixed $entry): string
    {
        return trim((string) (is_array($entry) ? ($entry['adm_no'] ?? $entry[0] ?? '') : ''));
    }
}
