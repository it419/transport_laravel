<?php

namespace App\Queries\Tour;

use App\Queries\AcademyRows;
use App\Queries\Maps\RouteQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Special Tour. Listing rule copied from CI3 Specialtour::tour_listing (decision ST1): status = 1, the staff
 * member's academies, optional academy, a month of the date entered (only with year and month; CI3 bound the month at
 * day 31, which MariaDB reads as the month's end, so the real last day gives the same rows), newest entered first
 * (ties: newest id). Names come from academy, tour_type and banks in the same query (CI3 ran one query per row).
 */
final class TourQuery
{
    public const PER_PAGE = 25;

    public const FIRST_YEAR = 2022; // CI3's year list starts here

    /** @param  list<int>|null  $allowed  the staff member's academies (null = all) */
    public function listing(?array $allowed, ?int $academyId, ?int $year, ?int $month, string $approval): Builder
    {
        return $this->base($allowed)
            ->when($academyId !== null, fn ($q) => $q->where('t.academy_id', $academyId))
            ->when($year !== null && $month !== null, function ($q) use ($year, $month) {
                $start = Carbon::create($year, $month, 1);

                return $q->whereBetween('t.added_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
            })
            ->when($approval === 'waiting', fn ($q) => $q->where('t.approved', 0))
            ->when($approval === 'approved', fn ($q) => $q->where('t.approved', 1))
            ->orderByDesc('t.added_date')->orderByDesc('t.tour_id')
            ->select(['t.*', 'a.academy as academy_name', 'tt.tour_type as type_name', 'b.bank_name']);
    }

    /** One active tour within the staff member's academies, with names and who entered it. */
    public function find(int $id, ?array $allowed): ?object
    {
        return $this->base($allowed)
            ->leftJoin('staff as s', 's.staff_id', '=', 't.created_by')
            ->where('t.tour_id', $id)
            ->first(['t.*', 'a.academy as academy_name', 'tt.tour_type as type_name', 'b.bank_name',
                DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as added_by_name")]);
    }

    /** @return array<int, string> active academies (within the staff member's) by name */
    public function academyOptions(?array $allowed): array
    {
        return DB::table('academy')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('academy')->pluck('academy', 'academy_id')->map(fn ($name) => self::clean($name))->all();
    }

    /** @return array<int, string> active tour types, with plain spaces */
    public function typeOptions(): array
    {
        return DB::table('tour_type')->where('status', 1)->orderBy('type_id')->pluck('tour_type', 'type_id')->map(fn ($name) => self::clean($name))->all();
    }

    /** @return array<int, string> the Banks list (Software Management) by name */
    public function bankOptions(): array
    {
        return DB::table('banks')->orderBy('bank_name')->pluck('bank_name', 'id')->map(fn ($name) => self::clean($name))->all();
    }

    /** @return array<int, int> CI3's year list: 2022 to this year */
    public function yearOptions(): array
    {
        $years = range(self::FIRST_YEAR, (int) now()->year);

        return array_combine($years, $years);
    }

    /**
     * An academy's active tours this financial year (from 1 April, by date entered), for the form's side panel.
     * Distances and amounts that are not plain numbers (old rows) are left out of the sums.
     *
     * @return array{tours: int, km: float, amount: float, since: string}
     */
    public function summary(int $academyId, ?int $except = null): array
    {
        $since = RouteQuery::yearStart();
        $rows = DB::table('tour')->where('status', 1)->where('academy_id', $academyId)->where('added_date', '>=', $since)
            ->when($except !== null, fn ($q) => $q->where('tour_id', '<>', $except))
            ->get(['distance', 'amount']);
        $sum = fn (string $column) => (float) $rows->sum(fn ($r) => is_numeric(trim((string) $r->{$column})) ? (float) trim((string) $r->{$column}) : 0);

        return ['tours' => $rows->count(), 'km' => $sum('distance'), 'amount' => $sum('amount'), 'since' => $since];
    }

    /**
     * Active tours of the same academy with the same vehicle number (ignoring spaces and case) and from date.
     *
     * @param  string  $fromDate  Y-m-d
     * @return list<array{tour_id: int, added_date: string, to_tour: string}>
     */
    public function duplicates(int $academyId, string $vehicleNo, string $fromDate, ?int $except = null): array
    {
        $vehicle = self::plate($vehicleNo);
        $date = Carbon::hasFormat($fromDate, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $fromDate)->format('m/d/Y') : null;
        if ($vehicle === '' || $date === null) {
            return [];
        }

        return DB::table('tour')->where('status', 1)->where('academy_id', $academyId)->where('from_date', $date)
            ->whereRaw("UPPER(REPLACE(REPLACE(REPLACE(vehicle_no, ' ', ''), '-', ''), '\t', '')) = ?", [$vehicle])
            ->when($except !== null, fn ($q) => $q->where('tour_id', '<>', $except))
            ->orderByDesc('tour_id')->limit(5)->get(['tour_id', 'added_date', 'to_tour'])
            ->map(fn ($r) => ['tour_id' => (int) $r->tour_id, 'added_date' => (string) $r->added_date, 'to_tour' => (string) $r->to_tour])->all();
    }

    /** Active tours waiting for approval within the staff member's academies (Home figure, ST9). */
    public function waitingCount(?array $allowed): int
    {
        return DB::table('tour')->where('status', 1)->where('approved', 0)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))->count();
    }

    /** @return list<array{approved: bool, by: string, at: string}> newest first */
    public function approvals(int $tourId): array
    {
        return DB::table('lv_tour_approvals as h')->leftJoin('staff as s', 's.staff_id', '=', 'h.staff_id')
            ->where('h.tour_id', $tourId)->orderByDesc('h.created_at')->orderByDesc('h.id')
            ->get(['h.approved', 'h.created_at', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as name")])
            ->map(fn ($r) => ['approved' => (bool) $r->approved, 'by' => (string) $r->name, 'at' => (string) $r->created_at])->all();
    }

    /** A vehicle number without spaces, dashes or tabs, upper-cased. */
    public static function plate(string $vehicleNo): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/u', '', $vehicleNo));
    }

    /** The export columns after SRNO (CI3 csv_download and pdf_download). */
    public const EXPORT_HEADERS = ['SRNO', 'Academy', 'Tour From', 'Tour To', 'Tour Type', 'From Date', 'To Date', 'Vehicle No', 'Distance', 'Seat Capacity', 'Vendor',
        'Vendor Contact', 'Vendor Bank', 'Vendor Account', 'Vendor IFSC', 'Vendor Bank Branch', 'Amount', 'Added Date', 'Approval Status'];

    /**
     * The export rows, as CI3 wrote them ('NA' for a missing academy, type or bank), in the list's order.
     *
     * @return list<list<string>> without SRNO
     */
    public function exportRows(?array $allowed, ?int $academyId, ?int $year, ?int $month, string $approval = ''): array
    {
        return $this->listing($allowed, $academyId, $year, $month, $approval)->get()->map(fn ($r) => [
            $r->academy_name !== null ? (string) $r->academy_name : 'NA', (string) $r->from_tour, (string) $r->to_tour,
            $r->type_name !== null ? (string) $r->type_name : 'NA', (string) $r->from_date, (string) $r->to_date, (string) $r->vehicle_no,
            (string) $r->distance, (string) $r->seat_capacity, (string) $r->vendor, (string) $r->vendor_contact,
            $r->bank_name !== null ? (string) $r->bank_name : 'NA', (string) $r->vendor_account, (string) $r->vendor_ifsc, (string) $r->vendor_branch,
            (string) $r->amount, (string) $r->added_date, (int) $r->approved === 1 ? 'Approved' : 'Not Approved',
        ])->all();
    }

    /** A tour date as CI3 stores it: mm/dd/yyyy text (a few old rows have a 2-digit year, mm/dd/yy); null if unreadable. */
    public static function parseTourDate(?string $stored): ?Carbon
    {
        $stored = trim((string) $stored);
        foreach (['m/d/Y' => '/^\d{2}\/\d{2}\/\d{4}$/', 'm/d/y' => '/^\d{2}\/\d{2}\/\d{2}$/'] as $format => $shape) {
            if (preg_match($shape, $stored) && Carbon::hasFormat($stored, $format)) {
                return Carbon::createFromFormat('!'.$format, $stored);
            }
        }

        return null;
    }

    /** A tour date shown as "15 Aug 2026"; anything unreadable as stored. */
    public static function tourDate(?string $stored): string
    {
        return self::parseTourDate($stored)?->format('d M Y') ?? trim((string) $stored);
    }

    /** The stored document name, or null when there is none ('0' is CI3's record of a failed upload). */
    public static function document(?string $stored): ?string
    {
        $stored = trim((string) $stored);

        return $stored === '' || $stored === '0' ? null : $stored;
    }

    /** An amount as stored, with Indian digit grouping when it is a plain number. */
    public static function money(?string $stored): string
    {
        $stored = trim((string) $stored);
        if (! is_numeric($stored)) {
            return $stored;
        }
        [$whole, $fraction] = array_pad(explode('.', number_format((float) $stored, 2, '.', '')), 2, '00');
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return '₹'.$grouped.($fraction === '00' ? '' : '.'.$fraction);
    }

    /** Text from a legacy table with non-breaking spaces as plain spaces, trimmed. */
    public static function clean(?string $text): string
    {
        return trim(str_replace("\u{00A0}", ' ', (string) $text));
    }

    private function base(?array $allowed): Builder
    {
        return DB::table('tour as t')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 't.academy_id') // one row per academy id (CI3 getAcademyById)
            ->leftJoin('tour_type as tt', 'tt.type_id', '=', 't.type_id')
            ->leftJoin('banks as b', 'b.id', '=', 't.vendor_bank_id')
            ->where('t.status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('t.academy_id', $allowed));
    }
}
