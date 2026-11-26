<?php

namespace App\Shell;

/**
 * Picks a sidebar icon for a CI3 menu group from its name (management_type_name).
 * The names come from the database, so matching is by keyword; the first rule that matches wins.
 * Every icon returned here must exist in resources/views/components/ui/icon.blade.php.
 */
final class MenuIcon
{
    /** @var list<array{0: string, 1: string}> regex (case-insensitive, whole words) => icon */
    private const RULES = [
        ['dashboard', 'layout-dashboard'],
        ['incentive', 'receipt'],
        ['student', 'graduation'],
        ['insurance', 'shield-check'],
        ['parking', 'parking'],
        ['generator|battery', 'zap'],
        ['diesel|fuel', 'fuel'],
        ['seat', 'building'],
        ['route', 'route'],
        ['map|tour|trip|km', 'map'],
        ['attendance|working days|register', 'calendar-check'],
        ['driver|conductor|staff|interview|telecalling', 'users'],
        ['vehicle|tyre|van', 'bus'],
        ['bills?|installments?|rate|price|allowance|settlement', 'receipt'],
        ['notice|notification', 'bell'],
        ['document|documents|formats?|stationary', 'file-text'],
        ['reports?|log|manualaudit|audit', 'chart'],
        ['sim', 'phone'],
        ['service', 'wrench'],
        ['tasks?', 'clipboard'],
        ['agency|vendor', 'briefcase'],
        ['asset|material|software', 'package'],
    ];

    public static function for(string $groupName): string
    {
        foreach (self::RULES as [$pattern, $icon]) {
            if (preg_match('/\b(?:'.$pattern.')\b/i', $groupName) === 1) {
                return $icon;
            }
        }

        return 'folder';
    }
}
