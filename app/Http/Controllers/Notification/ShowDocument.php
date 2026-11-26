<?php

namespace App\Http\Controllers\Notification;

use App\Queries\Notification\NotificationQuery;
use App\Services\Notification\Notifications;
use App\Support\LegacyUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A notice's document from CI3's notification/notification_document folder, for the listing permission, or for the
 * staff of the notice's role while it is active (the dashboard's Document link; CI3 linked the file directly).
 */
class ShowDocument
{
    public function __invoke(Request $request, int $notification, NotificationQuery $query, LegacyUploads $uploads)
    {
        $row = $query->find($notification);
        $ownRole = $row !== null && (int) $row->status === 1 && (int) $row->role_id !== 1 && (int) $row->role_id === $request->user()->legacyRoleId();
        // 403 before 404: someone without the permission learns nothing about which notices exist
        $ownRole || Gate::authorize('menu', 'notification');
        $row ?? abort(404);
        $name = trim((string) $row->notification_document);

        return ($name !== '' ? $uploads->response(Notifications::DOCUMENTS, $name, 'Notice '.$notification.' document') : null) ?? abort(404);
    }
}
