<?php

namespace App\Services\Vendor;

use App\Integrations\SurePass\PanCheck;
use App\Queries\Vendor\VendorQuery;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Vendor Management writes, in CI3's row shape (Vendor::savevendor, updatevendor, verify_vendor, save_discontinue_vendor,
 * change_status2): vehicle pages, payments, insurance, notices, the cron and the staff app read these rows.
 */
final class Vendors
{
    /** The form's columns. */
    public const COLUMNS = ['academy_id', 'vendor_name', 'address', 'pan_no', 'gst_no', 'mobile_no', 'bank_name', 'bank_branchname', 'account_no',
        'ifsc_code', 'any_relative_working', 'yes_any_relative_working', 'any_child_studying', 'yes_any_child_studying'];

    /** CI3's four document columns, each in its own folder under vendor/ (assets/uploads/vendor/<kind>). */
    public const DOCUMENTS = ['account_document', 'pan_document', 'aadhar_document', 'anyother_document'];

    public function __construct(private readonly VendorQuery $query) {}

    public static function folder(string $document): string
    {
        return 'vendor/'.$document;
    }

    /**
     * CI3 savevendor: a "KL" + six digits code, the academy's zone, today, active, not approved. The PAN check is the
     * server's own (VN1), never the browser's. A PAN another vendor has is refused (CI3's only check).
     *
     * @param  array<string, mixed>  $fields  keyed by COLUMNS
     * @param  array<string, string>  $documents  stored file names keyed by DOCUMENTS
     */
    public function create(array $fields, array $documents, ?PanCheck $check, int $by): int
    {
        $row = $this->row($fields);

        return Cache::lock('vendor-create', 10)->block(5, function () use ($row, $documents, $check, $by) {
            $this->refusePan($row['pan_no'], null);

            $files = array_merge(array_fill_keys(self::DOCUMENTS, ''), array_intersect_key($documents, array_flip(self::DOCUMENTS)));

            return (int) DB::table('vendor')->insertGetId($row + self::panColumns($check) + $files + [
                'vendor_code' => $this->newCode(), 'created_by' => $by, 'added_date' => now()->toDateString(), 'status' => '1',
                'vendor_approval_status' => 0, 'discontinue_remarks' => '', 'discontinue_status' => 0, 'assign_vendor' => 0,
            ], 'vendor_id');
        });
    }

    /**
     * CI3 updatevendor, keeping the vendor code (CI3 made a new one on every save, while reports show it) and the creator.
     * A changed PAN drops the old check unless a new one is given, and may not be another vendor's.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $documents  only the replaced ones
     */
    public function update(int $id, array $fields, array $documents, ?PanCheck $check): void
    {
        DB::transaction(function () use ($id, $fields, $documents, $check) {
            $current = DB::table('vendor')->where('vendor_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            $row = $this->row($fields);
            $panChanged = $row['pan_no'] !== trim((string) $current->pan_no);
            if ($panChanged) {
                $this->refusePan($row['pan_no'], $id);
            }
            $pan = $check !== null ? self::panColumns($check) : ($panChanged ? self::panColumns(null) : []);
            DB::table('vendor')->where('vendor_id', $id)->update($row + $pan + array_intersect_key($documents, array_flip(self::DOCUMENTS)));
        });
    }

    /**
     * CI3 verify_vendor. Approving is refused while another approved vendor has one of this vendor's vehicles (a
     * discontinued vendor keeps its vehicles, VN3, and they may have been given to someone else meanwhile; review).
     */
    public function setApproval(int $id, bool $approved): void
    {
        DB::transaction(function () use ($id, $approved) {
            // The same lock as VendorVehicles::assign: approved vendors' lists cannot change meanwhile.
            DB::table('vendor')->where('vendor_approval_status', 1)->orWhere('vendor_id', $id)->lockForUpdate()->get(['vendor_id']);
            $vendor = DB::table('vendor')->where('vendor_id', $id)->first() ?? throw new RecordNotFoundException;
            if ($approved) {
                $mine = VendorQuery::vehicleIds($vendor->assigned_vehicle);
                $held = $mine === [] ? [] : DB::table('vendor')->where('vendor_approval_status', 1)->where('vendor_id', '!=', $id)
                    ->pluck('assigned_vehicle')->flatMap(fn ($list) => VendorQuery::vehicleIds($list))->intersect($mine)->values()->all();
                if ($held !== []) {
                    $rcs = DB::table('vehicle')->whereIn('vehicle_id', $held)->pluck('rc_number')->implode(', ');
                    throw new VendorRefused('Another approved vendor now has '.$rcs.'. Take '.(count($held) === 1 ? 'it' : 'them').' off this vendor first.');
                }
            }
            DB::table('vendor')->where('vendor_id', $id)->update(['vendor_approval_status' => $approved ? 1 : 0]);
        });
    }

    /** CI3 save_discontinue_vendor: inactive, discontinued, not approved; its vehicles stay assigned (VN3, as CI3). */
    public function discontinue(int $id, string $remarks): void
    {
        $this->exists($id);
        // CI3 writes 0 into enum('0','1'), which MySQL keeps as '' (295 such rows); written the same way.
        DB::table('vendor')->where('vendor_id', $id)->update(['status' => 0, 'discontinue_remarks' => mb_substr(trim($remarks), 0, 111),
            'discontinue_status' => 1, 'vendor_approval_status' => 0]);
    }

    /** CI3 change_status2 from the discontinued list: active again (still to be approved). */
    public function continue(int $id): void
    {
        $this->exists($id);
        DB::table('vendor')->where('vendor_id', $id)->update(['status' => '1', 'discontinue_status' => 0]);
    }

    private function exists(int $id): void
    {
        DB::table('vendor')->where('vendor_id', $id)->exists() || throw new RecordNotFoundException;
    }

    /** @return array<string, mixed> */
    private static function panColumns(?PanCheck $check): array
    {
        return $check === null
            ? ['pan_verify' => 0, 'pan_name' => null, 'pan_cat' => null, 'pan_response' => null]
            : ['pan_verify' => $check->verified ? 1 : 0, 'pan_name' => $check->name, 'pan_cat' => $check->category, 'pan_response' => $check->response ?: null];
    }

    /** @param array<string, mixed> $fields @return array<string, mixed> */
    private function row(array $fields): array
    {
        $row = [];
        foreach (self::COLUMNS as $column) {
            $row[$column] = $column === 'academy_id' ? (int) $fields[$column] : trim((string) ($fields[$column] ?? ''));
        }
        $row['zone_id'] = (int) (DB::table('academy')->where('academy_id', $row['academy_id'])->orderByRaw('status = 1 DESC')->orderBy('id')->value('zone_id') ?? 0);
        $row['yes_any_relative_working'] = $row['any_relative_working'] === 'Yes' ? $row['yes_any_relative_working'] : '';
        $row['yes_any_child_studying'] = $row['any_child_studying'] === 'Yes' ? $row['yes_any_child_studying'] : '';

        return $row;
    }

    private function refusePan(string $pan, ?int $exceptId): void
    {
        $other = $this->query->panTakenBy($pan, $exceptId);
        if ($other !== null) {
            throw new VendorRefused($other->vendor_name.' already has this PAN.');
        }
    }

    /** CI3 randomPassword(): "KL" + six digits from its alphabet; unlike CI3, never one another vendor has. */
    private function newCode(): string
    {
        $alphabet = '1234567890234';
        for ($try = 0; $try < 50; $try++) {
            $code = 'KL';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            if (! DB::table('vendor')->where('vendor_code', $code)->exists()) {
                return $code;
            }
        }
        throw new \RuntimeException('No free vendor code after 50 tries.');
    }
}
