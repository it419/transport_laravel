<?php

namespace App\Http\Controllers\Battery;

use App\Livewire\Battery\BatteryAccess;
use App\Livewire\Battery\BatteryForm;
use App\Queries\Battery\BatteryQuery;
use App\Support\LegacyUploads;
use Illuminate\Support\Facades\DB;

/**
 * A battery's or a change's document (CI3's battery/battery_document folder) and a verification photo (battery/
 * battery_img; CI3 linked the public files): only within the user's academies; photos for admins only, as the page.
 */
class ShowFile
{
    public function document(int $battery, BatteryQuery $query, LegacyUploads $uploads)
    {
        BatteryAccess::authorize('battery');
        $b = $query->find($battery, BatteryAccess::academies()) ?? abort(404);

        return $uploads->response(BatteryForm::FOLDER, basename((string) $b->battery_document), 'battery '.$b->rc_number.' '.$b->battery_serial_number) ?? abort(404);
    }

    public function logDocument(int $log, BatteryQuery $query, LegacyUploads $uploads)
    {
        BatteryAccess::authorize('battery');
        $l = $query->changes(BatteryAccess::academies())->where('l.id', $log)->first() ?? abort(404);

        return $uploads->response(BatteryForm::FOLDER, basename((string) $l->battery_document), 'old battery '.$l->rc_number.' '.$l->battery_serial_number) ?? abort(404);
    }

    public function photo(int $verification, LegacyUploads $uploads)
    {
        BatteryAccess::authorize('battery');
        BatteryAccess::authorizeAdmin();
        $name = DB::table('battery_verification')->where('bv_id', $verification)->value('battery_img') ?? abort(404);

        return $uploads->response('battery/battery_img', basename((string) $name), 'battery verification '.$verification) ?? abort(404);
    }
}
