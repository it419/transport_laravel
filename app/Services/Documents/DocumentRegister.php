<?php

namespace App\Services\Documents;

use App\Queries\Documents\DocumentQuery;
use App\Support\LegacyIds;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Writes for Document Management: the papers' status per vehicle (document_type, CI3 Document::save_document) and the
 * issues (CI3 save_issued, plus the history in lv_document_issues, decision DM4).
 *
 * One rule ties them together: a paper is out exactly while its status is "Issued". Issuing sets it, returning sets
 * it back to "At Office", and an open issue whose papers left "Issued" another way (the documents page here or in
 * CI3) is closed by reconcile() with a note saying so, on the next write for that vehicle.
 *
 * The history table is Laravel's (lv_ prefix) but lives in the same database, so it is written through the legacy
 * connection by its full name: paper statuses and history then change in one transaction.
 */
final class DocumentRegister
{
    public const FOLDER = 'document';

    private const HISTORY = 'lv_document_issues';

    public function __construct(private readonly LegacyUploads $uploads, private readonly DocumentQuery $query) {}

    /**
     * Saves the papers a user changed on the documents page of a category. Only papers whose value differs from what
     * the page loaded are written (a page opened earlier never undoes someone else's change); everything is checked
     * before anything is written. Only active vehicles of the category (DM3) within the given academies (H7); statuses
     * from CI3's list (DM2).
     *
     * @param  array<int, array<string, mixed>>  $rows  vehicle_id => paper => status as submitted
     * @param  array<int, array<string, string>>  $loaded  vehicle_id => paper => status as the page loaded it
     * @param  list<int>|null  $academies  only vehicles of these academies (the user's, H7); null = every academy
     * @return int vehicles written
     */
    public function save(int $category, array $rows, array $loaded, int $staffId, ?array $academies = null): int
    {
        $vehicles = collect($this->query->vehiclesForCategory($category, $academies))->keyBy('vehicle_id');

        $changes = [];
        $errors = [];
        foreach ($rows as $vehicleId => $papers) {
            $vehicle = $vehicles[(int) $vehicleId] ?? null;
            if ($vehicle === null || ! is_array($papers)) {
                continue;
            }
            foreach (array_keys(DocumentQuery::PAPERS) as $paper) {
                if (! array_key_exists($paper, $papers)) {
                    continue;
                }
                $value = $papers[$paper];
                $was = (string) ($loaded[$vehicleId][$paper] ?? $vehicle->{$paper});
                if (! is_string($value) && $value !== null) {
                    $errors["papers.{$vehicleId}.{$paper}"] = 'Choose one of the statuses.';

                    continue;
                }
                $value = trim((string) $value);
                if ($value === $was) {
                    continue;
                }
                if ($value !== '' && ! isset(DocumentQuery::STATUSES[$value])) {
                    $errors["papers.{$vehicleId}.{$paper}"] = 'Choose one of the statuses.';

                    continue;
                }
                $changes[(int) $vehicleId][$paper] = $value;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $today = now()->toDateString();
        $stamp = ['vehicle_sub_type' => $category, 'created_by' => $staffId, 'added_date' => $today, 'status' => 1];
        $columns = fn (array $papers) => collect($papers)->mapWithKeys(fn ($v, $p) => [DocumentQuery::PAPERS[$p]['column'] => $v])->all();

        // Existing rows in one transaction; new rows after it (LegacyIds must run outside a transaction).
        DB::transaction(function () use ($changes, $vehicles, $stamp, $columns) {
            // Lock order everywhere: the vehicles' document_type rows (by id), then their history rows.
            DB::table('document_type')->whereIn('vehicle_id', array_keys($changes) ?: [0])->orderBy('id')->lockForUpdate()->pluck('id');
            foreach ($changes as $vehicleId => $papers) {
                $rowId = $vehicles[$vehicleId]->row_id;
                if ($rowId !== null) {
                    DB::table('document_type')->where('id', $rowId)->update($columns($papers) + $stamp);
                    $this->reconcile($vehicleId);
                }
            }
        }, 3);
        foreach ($changes as $vehicleId => $papers) {
            if ($vehicles[$vehicleId]->row_id === null && array_filter($papers) !== []) {
                $all = $columns(array_fill_keys(array_keys(DocumentQuery::PAPERS), ''));
                LegacyIds::insert('document_type', 'id', fn (int $id) => DB::table('document_type')->insert(
                    ['id' => $id, 'vehicle_id' => $vehicleId, 'academy_id' => (int) $vehicles[$vehicleId]->academy_id] + $columns($papers) + $all + $stamp,
                ));
            }
        }

        return count($changes);
    }

    /**
     * Hands papers out: they become "Issued", CI3's single issue record (issued_name/date/file) shows this issue, and
     * the history gets a row. A paper that is out (status "Issued") can't be issued again until it is returned.
     *
     * @param  list<string>  $papers  rc, permit, fitness
     * @return int the history row id
     */
    public function issue(int $vehicleId, array $papers, string $issuedTo, ?string $mobile, string $issuedOn, ?string $purpose, ?UploadedFile $file, int $staffId): int
    {
        $papers = array_values(array_intersect(array_keys(DocumentQuery::PAPERS), $papers));
        if ($papers === []) {
            throw ValidationException::withMessages(['issuePapers' => 'Choose at least one paper.']);
        }
        $rowId = $this->rowFor($vehicleId);
        $stored = $file ? $this->uploads->store($file, self::FOLDER) : null;

        try {
            return DB::transaction(function () use ($vehicleId, $papers, $issuedTo, $mobile, $issuedOn, $purpose, $stored, $staffId, $rowId) {
                DB::table('document_type')->where('vehicle_id', $vehicleId)->orderBy('id')->lockForUpdate()->get(['id']);
                $this->reconcile($vehicleId);
                $out = $this->query->papersOut([$vehicleId])[$vehicleId] ?? [];
                $this->trackUntracked($vehicleId, $out);
                if ($already = array_values(array_intersect($papers, $out))) {
                    throw ValidationException::withMessages(['issuePapers' => implode(', ', array_map(fn ($p) => DocumentQuery::PAPERS[$p]['label'], $already))
                        .(count($already) === 1 ? ' is' : ' are').' already out. Mark '.(count($already) === 1 ? 'it' : 'them').' returned first.']);
                }

                $update = ['issued_name' => trim($issuedTo), 'issued_date' => $issuedOn, 'issued_file' => $stored ?? ''];
                foreach ($papers as $paper) {
                    $update[DocumentQuery::PAPERS[$paper]['column']] = 'Issued';
                }
                DB::table('document_type')->where('id', $rowId)->update($update);

                return (int) DB::table(self::HISTORY)->insertGetId([
                    'vehicle_id' => $vehicleId, 'papers' => implode(',', $papers), 'issued_to' => trim($issuedTo),
                    'issued_mobile' => $mobile !== null && trim($mobile) !== '' ? trim($mobile) : null, 'issued_on' => $issuedOn,
                    'purpose' => $purpose !== null && trim($purpose) !== '' ? trim($purpose) : null, 'file' => $stored,
                    'issued_by' => $staffId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }, 3);
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->delete(self::FOLDER, $stored);
            }

            throw $e;
        }
    }

    /**
     * Papers of an issue back: those still "Issued" go back to "At Office" and the issue is closed.
     *
     * @throws RecordNotFoundException when the issue is already closed
     */
    public function markReturned(int $issueId, string $returnedOn, int $staffId): void
    {
        // The vehicle is read before the transaction, so the transaction's first read is a locking one.
        $vehicleId = DB::table(self::HISTORY)->where('id', $issueId)->value('vehicle_id') ?? throw new RecordNotFoundException('This issue does not exist.');
        DB::transaction(function () use ($issueId, $vehicleId, $returnedOn, $staffId) {
            DB::table('document_type')->where('vehicle_id', $vehicleId)->orderBy('id')->lockForUpdate()->get(['id']);
            $issue = DB::table(self::HISTORY)->where('id', $issueId)->lockForUpdate()->first();
            if ($issue === null || $issue->returned_on !== null) {
                throw new RecordNotFoundException('This issue is already closed.');
            }
            self::notBefore($returnedOn, $issue->issued_on);
            $this->backToOffice((int) $issue->vehicle_id, explode(',', (string) $issue->papers));
            DB::table(self::HISTORY)->where('id', $issueId)->update(['returned_on' => $returnedOn, 'returned_by' => $staffId, 'updated_at' => now()]);
        }, 3);
    }

    /**
     * Papers out with no open issue (issued in the old system, or set to "Issued" on the documents page): they go back
     * to "At Office", and the history records the issue with only what CI3 kept (name, date, file; unknown stays empty).
     *
     * @throws RecordNotFoundException when none of those papers is out any more
     */
    public function returnUntracked(int $vehicleId, string $returnedOn, int $staffId): void
    {
        DB::transaction(function () use ($vehicleId, $returnedOn, $staffId) {
            DB::table('document_type')->where('vehicle_id', $vehicleId)->orderBy('id')->lockForUpdate()->get(['id']);
            $this->reconcile($vehicleId);
            $tracked = collect($this->query->openIssues([$vehicleId])[$vehicleId] ?? [])->flatMap(fn ($i) => $i->papers)->all();
            $papers = array_values(array_diff($this->query->papersOut([$vehicleId])[$vehicleId] ?? [], $tracked));
            if ($papers === []) {
                throw new RecordNotFoundException('These papers are no longer out.');
            }
            $row = $this->query->currentRow($vehicleId);
            $issuedOn = $row && $row->issued_date && $row->issued_date !== '0000-00-00' ? substr((string) $row->issued_date, 0, 10) : null;
            self::notBefore($returnedOn, $issuedOn);

            DB::table(self::HISTORY)->insert([
                'vehicle_id' => $vehicleId, 'papers' => implode(',', $papers),
                'issued_to' => $row && trim((string) $row->issued_name) !== '' ? trim((string) $row->issued_name) : null,
                'issued_on' => $issuedOn, 'file' => $row && trim((string) $row->issued_file) !== '' ? trim((string) $row->issued_file) : null,
                'issued_by' => null, 'returned_on' => $returnedOn, 'returned_by' => $staffId,
                'note' => 'Issued without a record here (old system or the documents page); details as the old system kept them.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->backToOffice($vehicleId, $papers);
        }, 3);
    }

    /**
     * Open issues whose papers are no longer "Issued" (changed on a documents page, here or in CI3): their papers are
     * trimmed to those still out, and an issue with none left is closed with a note. Call inside a transaction that
     * holds the vehicle's document_type rows.
     */
    public function reconcile(int $vehicleId): void
    {
        $out = $this->query->papersOut([$vehicleId])[$vehicleId] ?? [];
        foreach (DB::table(self::HISTORY)->where('vehicle_id', $vehicleId)->whereNull('returned_on')->lockForUpdate()->get() as $issue) {
            $papers = array_values(array_filter(explode(',', (string) $issue->papers)));
            $still = array_values(array_intersect($papers, $out));
            if ($still === $papers) {
                $out = array_values(array_diff($out, $still));

                continue;
            }
            DB::table(self::HISTORY)->where('id', $issue->id)->update($still === []
                ? ['returned_on' => now()->toDateString(), 'returned_by' => null, 'note' => 'Closed: the papers were given another status on the documents page.', 'updated_at' => now()]
                : ['papers' => implode(',', $still), 'note' => 'Some papers were given another status on the documents page.', 'updated_at' => now()]);
            $out = array_values(array_diff($out, $still));
        }
    }

    /**
     * Papers out with no open issue (old system, or set to "Issued" on a documents page) get an open history row with the
     * details the vehicle's row holds now, before a new issue overwrites them (CI3 keeps a single issue record).
     *
     * @param  list<string>  $out  the vehicle's papers out
     */
    private function trackUntracked(int $vehicleId, array $out): void
    {
        $tracked = collect($this->query->openIssues([$vehicleId])[$vehicleId] ?? [])->flatMap(fn ($i) => $i->papers)->all();
        $untracked = array_values(array_diff($out, $tracked));
        if ($untracked === []) {
            return;
        }
        $row = $this->query->currentRow($vehicleId);
        DB::table(self::HISTORY)->insert([
            'vehicle_id' => $vehicleId, 'papers' => implode(',', $untracked),
            'issued_to' => $row && trim((string) $row->issued_name) !== '' ? trim((string) $row->issued_name) : null,
            'issued_on' => $row && $row->issued_date && $row->issued_date !== '0000-00-00' ? substr((string) $row->issued_date, 0, 10) : null,
            'file' => $row && trim((string) $row->issued_file) !== '' ? trim((string) $row->issued_file) : null,
            'issued_by' => null,
            'note' => 'Issued without a record here (old system or the documents page); details as the old system kept them.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  list<string>  $papers */
    private function backToOffice(int $vehicleId, array $papers): void
    {
        foreach (array_intersect(array_keys(DocumentQuery::PAPERS), $papers) as $paper) {
            $column = DocumentQuery::PAPERS[$paper]['column'];
            DB::table('document_type')->where('vehicle_id', $vehicleId)->where($column, 'Issued')->update([$column => 'At Office']);
        }
    }

    private static function notBefore(string $returnedOn, ?string $issuedOn): void
    {
        if ($issuedOn !== null && $returnedOn < substr($issuedOn, 0, 10)) {
            throw ValidationException::withMessages(['returnedOn' => 'The return date is before the issue date ('.date('d-m-Y', strtotime($issuedOn)).').']);
        }
    }

    /** The vehicle's row (DocumentQuery::currentRow), added (empty, as CI3 would) when it has none. */
    private function rowFor(int $vehicleId): int
    {
        $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->first(['vehicle_id', 'vehicle_sub_type', 'academy_id']);
        if ($vehicle === null) {
            throw ValidationException::withMessages(['vehicleId' => 'Choose a vehicle.']);
        }
        if ($row = $this->query->currentRow($vehicleId)) {
            return (int) $row->id;
        }

        return LegacyIds::insert('document_type', 'id', fn (int $id) => DB::table('document_type')->insert([
            'id' => $id, 'vehicle_id' => $vehicleId, 'vehicle_sub_type' => (int) $vehicle->vehicle_sub_type, 'academy_id' => (int) $vehicle->academy_id,
            'rc_document' => '', 'permit_document' => '', 'fitness_document' => '', 'status' => 1,
            'created_by' => 0, 'added_date' => now()->toDateString(),
        ]));
    }
}
