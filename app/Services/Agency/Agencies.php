<?php

namespace App\Services\Agency;

use App\Queries\Agency\AgencyQuery;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Agency Management writes, in CI3's row shape (Agency::saveagency, updateagency, verify_agency, delete_row): trust-vehicle
 * bills, generator bills, installments, advance deductions and Manual Audit (by name) read these rows.
 */
final class Agencies
{
    /** The form's fields => CI3's columns. */
    public const COLUMNS = [
        'agency_type_id', 'agency_name', 'gst_number', 'mobile_number', 'pan_no', 'address', 'bank_name', 'branch_name', 'account_number',
        'ifsc_code', 'any_relative_working', 'yes_any_relative_working', 'any_child_studying', 'yes_any_child_studying',
    ];

    public function __construct(private readonly AgencyQuery $query) {}

    /**
     * CI3 saveagency: the day as added_date, active, not approved, the adder as creator. A name or mobile number
     * another agency has is refused (AG3).
     *
     * @param  array<string, mixed>  $fields  keyed by COLUMNS
     */
    public function create(array $fields, int $by): int
    {
        $row = $this->row($fields);

        // One add at a time: two people adding the same agency at once cannot both pass the duplicate check (review).
        return Cache::lock('agency-create', 10)->block(5, function () use ($row, $by) {
            $this->refuseDuplicate($row, null);

            return (int) DB::table('agency')->insertGetId($row + [
                'agency_approval_status' => 0, 'created_by' => $by, 'status' => 1, 'added_date' => now()->format('Y-m-d').' 00:00:00',
            ], 'agency_id');
        });
    }

    /**
     * CI3 updateagency, keeping the creator (CI3 overwrote it with the editor), the approval, the status and the date.
     * A changed name or mobile number another agency has is refused (AG3).
     *
     * @param  array<string, mixed>  $fields  keyed by COLUMNS
     */
    public function update(int $id, array $fields): void
    {
        DB::transaction(function () use ($id, $fields) {
            $current = DB::table('agency')->where('agency_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            $row = $this->row($fields);
            // only a changed value is checked; stored values are compared trimmed, as the form compares them (review)
            $this->refuseDuplicate([
                'agency_name' => $row['agency_name'] !== trim((string) $current->agency_name) ? $row['agency_name'] : null,
                'mobile_number' => $row['mobile_number'] !== trim((string) $current->mobile_number) ? $row['mobile_number'] : null,
            ], $id);
            DB::table('agency')->where('agency_id', $id)->update($row);
        });
    }

    /** CI3 verify_agency: approved (1) or not (0). */
    public function setApproval(int $id, bool $approved): void
    {
        DB::table('agency')->where('agency_id', $id)->exists() || throw new RecordNotFoundException;
        DB::table('agency')->where('agency_id', $id)->update(['agency_approval_status' => $approved ? 1 : 0]);
    }

    /** CI3 delete_row for an unapproved agency, only when nothing uses it (AG2). */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $agency = DB::table('agency')->where('agency_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if ((int) $agency->agency_approval_status === 1) {
                throw new AgencyRefused($agency->agency_name.' is approved; only an agency that is not approved can be deleted.');
            }
            $uses = $this->query->uses($id);
            if ($uses !== []) {
                $where = collect($uses)->map(fn (int $count, string $label) => $count.' '.($count === 1 ? Str::singular($label) : $label))->values()->all();
                throw new AgencyRefused($agency->agency_name.' is used by '.implode(', ', $where).' and cannot be deleted.');
            }
            DB::table('agency')->where('agency_id', $id)->delete();
        });
    }

    /** @param array<string, mixed> $fields @return array<string, mixed> */
    private function row(array $fields): array
    {
        $row = [];
        foreach (self::COLUMNS as $column) {
            $row[$column] = $column === 'agency_type_id' ? (int) $fields[$column] : trim((string) ($fields[$column] ?? ''));
        }
        // the "who" text only goes with a Yes, as the form shows it
        $row['yes_any_relative_working'] = $row['any_relative_working'] === 'Yes' ? $row['yes_any_relative_working'] : '';
        $row['yes_any_child_studying'] = $row['any_child_studying'] === 'Yes' ? $row['yes_any_child_studying'] : '';

        return $row;
    }

    /** @param array{agency_name: ?string, mobile_number: ?string} $row  null = not checked (unchanged on edit) */
    private function refuseDuplicate(array $row, ?int $exceptId): void
    {
        foreach (['agency_name' => 'name', 'mobile_number' => 'mobile number'] as $column => $label) {
            $value = $row[$column] ?? null;
            if ($value === null) {
                continue;
            }
            $other = $this->query->duplicateOf($column, $value, $exceptId);
            if ($other !== null) {
                throw new AgencyRefused($other->agency_name.' already has this '.$label.'.');
            }
        }
    }
}
