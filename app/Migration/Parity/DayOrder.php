<?php

namespace App\Migration\Parity;

/**
 * CI3 listings order by a DATE column only, so rows of the same day come back in no fixed order; Laravel breaks the
 * tie by newest id. "Same order" therefore means: the same days in the same order, the same ids within each day.
 */
final class DayOrder
{
    /**
     * @param  list<array{0: int, 1: string}>  $legacy  [id, date] in CI3's order
     * @param  list<array{0: int, 1: string}>  $laravel  [id, date] in Laravel's order
     */
    public static function same(array $legacy, array $laravel): bool
    {
        return self::groups($legacy) === self::groups($laravel);
    }

    /** @return list<array{0: string, 1: list<int>}> consecutive rows of one day, ids sorted */
    private static function groups(array $rows): array
    {
        $groups = [];
        foreach ($rows as [$id, $date]) {
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last][0] === $date) {
                $groups[$last][1][] = $id;
            } else {
                $groups[] = [$date, [$id]];
            }
        }

        return array_map(function (array $group) {
            sort($group[1]);

            return $group;
        }, $groups);
    }
}
