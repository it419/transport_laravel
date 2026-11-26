<?php

namespace App\Shell;

/**
 * Sorts the CI3 menu groups (management_type_name) into the areas of the icon rail.
 * Matching is by keyword because the names live in the database; the first rule that matches wins,
 * and a group that matches nothing goes to "more" so it is never lost.
 */
final class MenuArea
{
    /** Rail order. "short" is the label under the rail icon, "label" the panel title. */
    public const AREAS = [
        'home' => ['label' => 'Home', 'short' => 'Home', 'icon' => 'home'],
        'fleet' => ['label' => 'Fleet', 'short' => 'Fleet', 'icon' => 'bus'],
        'people' => ['label' => 'People', 'short' => 'People', 'icon' => 'users'],
        'attendance' => ['label' => 'Attendance', 'short' => 'Attendance', 'icon' => 'calendar-check'],
        'billing' => ['label' => 'Fuel & Billing', 'short' => 'Billing', 'icon' => 'receipt'],
        'routes' => ['label' => 'Routes & Students', 'short' => 'Routes', 'icon' => 'route'],
        'office' => ['label' => 'Office', 'short' => 'Office', 'icon' => 'briefcase'],
        'reports' => ['label' => 'Reports', 'short' => 'Reports', 'icon' => 'chart'],
        'more' => ['label' => 'More', 'short' => 'More', 'icon' => 'folder'],
    ];

    /**
     * Each area's colour, so it can be found at a glance (sidebar and Home): the icon tile and the heading dot.
     * For navigation only, never for data or status. Full class names, so Tailwind finds them.
     */
    public const TONES = [
        'home' => ['tile' => 'bg-gold-200 text-gold-800 dark:bg-gold-400/15 dark:text-gold-300', 'dot' => 'bg-gold-500'],
        'fleet' => ['tile' => 'bg-sky-200 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300', 'dot' => 'bg-sky-500'],
        'people' => ['tile' => 'bg-violet-200 text-violet-800 dark:bg-violet-500/15 dark:text-violet-300', 'dot' => 'bg-violet-500'],
        'attendance' => ['tile' => 'bg-emerald-200 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', 'dot' => 'bg-emerald-500'],
        'billing' => ['tile' => 'bg-amber-200 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', 'dot' => 'bg-amber-500'],
        'routes' => ['tile' => 'bg-teal-200 text-teal-800 dark:bg-teal-500/15 dark:text-teal-300', 'dot' => 'bg-teal-500'],
        'office' => ['tile' => 'bg-indigo-200 text-indigo-800 dark:bg-indigo-500/15 dark:text-indigo-300', 'dot' => 'bg-indigo-500'],
        'reports' => ['tile' => 'bg-rose-200 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', 'dot' => 'bg-rose-500'],
        'more' => ['tile' => 'bg-slate-200 text-slate-700 dark:bg-slate-500/15 dark:text-slate-300', 'dot' => 'bg-slate-400'],
    ];

    /** @var list<array{0: string, 1: string}> regex (case-insensitive, whole words) => area. Order matters. */
    private const RULES = [
        ['dashboard|incentive', 'home'],
        ['vehicle seat', 'fleet'],
        ['driver seat|conductor seat', 'people'],
        ['transport register|reports?|log|manualaudit|audit', 'reports'],
        ['attendance|working days', 'attendance'],
        ['students?|routes?|map|tour|trip', 'routes'],
        ['diesel|fuel|generator|bills?|installments?|rate chart|allowance|extra km|agency|vendor|price', 'billing'],
        ['staff|driver|conductor|interview|telecalling|strike|settlement', 'people'],
        ['vehicle|tyre|battery|parking|insurance|service', 'fleet'],
        ['documents?|formats?|notice|notification|stationary|material|asset|sim|tasks?|software', 'office'],
    ];

    /** @return array{tile: string, dot: string} */
    public static function tone(string $area): array
    {
        return self::TONES[$area] ?? self::TONES['more'];
    }

    public static function for(string $groupName): string
    {
        foreach (self::RULES as [$pattern, $area]) {
            if (preg_match('/\b(?:'.$pattern.')\b/i', $groupName) === 1) {
                return $area;
            }
        }

        return 'more';
    }
}
