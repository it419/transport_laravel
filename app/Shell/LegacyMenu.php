<?php

namespace App\Shell;

use App\Auth\MenuPermission;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

/**
 * The CI3 sidebar (legacy/application/views/admin/include/sidebar.php) as data.
 * Non-admins: same tables and filters as CI3 (L3036-3169). Admins: every menu group, because CI3's
 * admin menu is hand-written (plan, deliberate difference 5). Every item is a CI3 path for the SSO bridge.
 */
final class LegacyMenu
{
    private const INCENTIVE_ROLES = ['cts', 'inspactor', 'cts_store_inchanger'];

    /**
     * Pages CI3's hand-written admin menu shows that are not in the `menu` table, by group: admins only (those pages
     * check no permission in CI3; Laravel lets admins in only).
     */
    private const ADMIN_EXTRAS = [
        // CI3's two Driver pages that no menu linked (DR3: admins only, each change recorded)
        1 => [
            ['label' => 'Assigned Flags', 'path' => 'driver/unassign_driver_conductor'],
            ['label' => 'Settle Fuel Transactions', 'path' => 'driver/update_transaction_status'],
        ],
        // CI3's hand-written battery links (their slugs were never in the menu table); "Last three year battery" led
        // nowhere in CI3 and now opens the old batteries page (BT4)
        4 => [
            ['label' => 'Battery Change Performa', 'path' => 'battery/battery_change_performa'],
            ['label' => 'Battery Verification', 'path' => 'battery/battery_verification'],
            ['label' => 'Last Three Year Battery', 'path' => 'battery/last_three_year_battery'],
        ],
        18 => [
            ['label' => 'Send Whatsapp Message', 'path' => 'notification/add_whatsappmessage'],
            ['label' => 'Send Whatsapp Attachment', 'path' => 'notification/add_whatsappattachment'],
            ['label' => 'Bulk Message', 'path' => 'notification/add_bulkmessage'],
            ['label' => 'Bulk Message Log', 'path' => 'notification/bulkmessage_log'],
        ],
    ];

    /** @var array<int, array> Menus already built in this request, by staff id (the class is bound scoped). */
    private array $built = [];

    public function __construct(private readonly MenuPermission $permissions) {}

    /**
     * @return list<array{key: string, label: string, items: list<array{label: string, path: string}>}> key: the
     *                                                                                                  management_type_id, or 'dashboard' / 'incentive' for CI3's two built-in groups
     */
    public function forUser(Staff $user): array
    {
        return $this->built[(int) $user->getAuthIdentifier()] ??= $this->build($user);
    }

    private function build(Staff $user): array
    {
        $role = $user->legacyRole();
        $isAdmin = $role === 'admin';
        $staffId = (int) $user->getAuthIdentifier();

        // CI3 redirects these users away from every page with a sidebar (modules.md § Legacy bugs #6).
        if (! $isAdmin && DB::table('staff_academy')->where('staff_id', $staffId)->where('status', 0)->exists()) {
            return [];
        }

        $menu = [['key' => 'dashboard', 'label' => 'Dashboard', 'items' => [['label' => 'Dashboard', 'path' => $isAdmin ? 'admindashboard' : 'staffdashboard']]]];

        if (in_array($role, self::INCENTIVE_ROLES, true)) {
            $menu[] = ['key' => 'incentive', 'label' => 'My Incentive', 'items' => [['label' => 'My Incentive', 'path' => 'staffincentive/my_incentive']]];
        }

        if ($isAdmin) {
            $groupIds = null; // all groups
            $allowedSlugs = null; // all items
        } else {
            $data = $this->permissions->permissionData($staffId, $user->legacyRoleId()) ?? [];
            $groupIds = is_array($data['management_type_id'] ?? null) ? array_map('intval', $data['management_type_id']) : [];
            $allowedSlugs = array_keys($data);

            if ($groupIds === []) {
                return $menu;
            }
        }

        $names = DB::table('management_type')
            ->when($groupIds !== null, fn ($q) => $q->whereIn('management_type_id', $groupIds))
            ->pluck('management_type_name', 'management_type_id')
            ->all();
        asort($names); // CI3 uses PHP asort, not SQL ORDER BY

        $rows = DB::table('menu')
            ->select(['management_type_id', 'menu_name', 'slug', 'controller_name', 'is_menu'])
            ->whereIn('management_type_id', array_keys($names))
            ->orderBy('menu_id')
            ->get()
            ->groupBy('management_type_id');

        foreach ($names as $typeId => $name) {
            $items = [];
            foreach ($rows->get($typeId, collect()) as $row) {
                // Loose in_array on purpose, like the CI3 sidebar.
                if ((int) $row->is_menu === 1 && ($allowedSlugs === null || in_array($row->slug, $allowedSlugs))) {
                    $items[] = ['label' => (string) $row->menu_name, 'path' => $row->controller_name.'/'.$row->slug];
                }
            }
            if ($isAdmin) {
                $items = [...$items, ...(self::ADMIN_EXTRAS[(int) $typeId] ?? [])];
            }
            $menu[] = ['key' => (string) $typeId, 'label' => (string) $name, 'items' => $items];
        }

        return $menu;
    }
}
