<?php

use App\Models\Staff;
use App\Shell\Launcher;
use App\Shell\LegacyMenu;
use App\Shell\ManagementFigures;
use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Notification Management in the menus: the ported pages, the admins' four extra pages, the area, the Home figure. */
beforeEach(function () {
    Legacy::managementType(18, 'Notification Management');
    Legacy::menu(18, 'Add Notification', 'add_notification', 'notification');
    Legacy::menu(18, 'List notification', 'notification', 'notification');
    Legacy::menu(18, 'Edit Notification', 'edit_notification', 'notification', 0);
});

function notificationMenuUser(int $roleId, array $permissions = []): Staff
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

it('opens every Notification page in Laravel', function () {
    expect(PortedPages::url('notification/add_notification'))->toBe(route('notification.create'))
        ->and(PortedPages::url('notification/notification'))->toBe(route('notification.index'))
        ->and(PortedPages::url('notification/add_whatsappmessage'))->toBe(route('notification.whatsapp'))
        ->and(PortedPages::url('notification/add_whatsappattachment'))->toBe(route('notification.attachment'))
        ->and(PortedPages::url('notification/add_bulkmessage'))->toBe(route('notification.bulk.create'))
        ->and(PortedPages::url('notification/bulkmessage_log'))->toBe(route('notification.bulk.log'));
});

it('gives admins CI3\'s four hand-written WhatsApp pages after the menu table\'s, and nobody else', function () {
    $admin = notificationMenuUser(1);
    $staff = notificationMenuUser(21, ['management_type_id' => [18], 'notification' => '1', 'add_notification' => '1']);

    $adminItems = collect(app(LegacyMenu::class)->forUser($admin))->firstWhere('key', '18')['items'];
    $staffItems = collect(app(LegacyMenu::class)->forUser($staff))->firstWhere('key', '18')['items'];

    expect(array_column($adminItems, 'label'))->toBe(['Add Notification', 'List notification', 'Send Whatsapp Message', 'Send Whatsapp Attachment', 'Bulk Message', 'Bulk Message Log'])
        ->and(array_column($staffItems, 'label'))->toBe(['Add Notification', 'List notification']);
});

it('keeps the Office area open on every Notification page', function () {
    $admin = notificationMenuUser(1);

    foreach (['notification.index', 'notification.create', 'notification.edit', 'notification.seen', 'notification.whatsapp', 'notification.attachment', 'notification.bulk.create', 'notification.bulk.log', 'notification.bulk.status'] as $route) {
        expect(app(Navigation::class)->forUser($admin, $route)['current'])->toBe('office');
    }
});

it('shows admins the bulk messages still sending, and others the notices switched on', function () {
    $admin = notificationMenuUser(1);
    $staff = notificationMenuUser(21, ['management_type_id' => [18], 'notification' => '1']);
    Legacy::notification(15, 'On');
    Legacy::notification(15, 'Off', ['status' => 0]);
    $batch = (int) DB::table('whatsapp_bulk_message_logs')->insertGetId(['filename' => 'f.pdf', 'file_url' => '', 'total_numbers' => 1, 'added_date' => '2026-11-23 10:00:00']);
    DB::table('whatsapp_bulk_message_queue')->insert(['batch_id' => $batch, 'send_to' => '919800000001', 'status' => 0]);
    $figures = app(ManagementFigures::class);

    expect($figures->for($admin, app(Launcher::class)->management($admin, '18')))
        ->toBe(['value' => 1, 'label' => 'bulk messages still sending', 'url' => route('notification.bulk.log')])
        ->and($figures->for($staff, app(Launcher::class)->management($staff, '18')))
        ->toBe(['value' => 1, 'label' => 'notices switched on', 'url' => route('notification.index')]);
});
