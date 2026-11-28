<?php

namespace App\Services\Continue;

use App\Support\LegacyIds;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Continuing a discontinued person (CI3 ContinueRequestModel + Continueprocess, the person part; CN1): the request is
 * stored in CI3's continue_request rows, the person is back with approvals reset and new documents, and the chosen
 * vehicle (New: a free one; Replace: the one of the person being replaced) is assigned when the person is approved
 * (apply(), inside the approver's transaction). CI3's app (Continue_api) writes the same rows, so either side applies
 * the other's requests. Types are data (TYPES): contract conductors now; contract drivers and trust staff join with
 * their modules.
 */
class ContinueRequests
{
    public const PENDING = 0;

    public const APPLIED = 1;

    public const CANCELLED = 2;

    /** Vehicles that carry a conductor (CI3 ContinueRequestModel::CONDUCTOR_SUB_TYPES). */
    public const CONDUCTOR_SUB_TYPES = [9, 10, 11, 12, 13];

    /** MySQL named lock held while a continue request is saved (C5). */
    public const SUBMIT_LOCK = 'continue-request-submit';

    /**
     * How each person type is stored and linked to vehicles (CI3 person_cfg / DOCUMENTS); documents: column =>
     * [label, folder under uploads/, image only]; pdf_only: the documents CI3's add form takes as PDF only (review C8).
     */
    public const TYPES = [
        'conductor' => [
            'table' => 'conductor', 'pk' => 'conductor_id', 'vtype' => 2, 'vcol' => 'conductor_id', 'vassign' => 'assign_conductor',
            'passign' => 'assign_conductor', 'approved' => 'conductor_approval_status', 'is_conductor' => true,
            'name' => 'conductor_name', 'mobile' => 'conductor_mobile_number', 'prev' => ['prev_conductor_id', 'prev_vehicle_id'],
            'counts' => ['vehicle_conductor_max_count', 'curr_conductor_count', 'max_conductor_allowed'],
            'documents' => [
                'conductor_adhaar_document' => ['Aadhaar', 'conductor/adhaar_document', false],
                'character_certificate' => ['Character certificate', 'conductor/character_document', false],
                'conductor_performa' => ['Conductor performa', 'conductor/conductor_performa', false],
                'gate_entry' => ['Gate entry', 'conductor/gate_entry', false],
                'any_other_conductor_document' => ['Photo', 'conductor/any_other_conductor_document', true],
            ],
            'pdf_only' => ['conductor_adhaar_document'],
        ],
        'driver' => [
            'table' => 'driver', 'pk' => 'driver_id', 'vtype' => 2, 'vcol' => 'driver_id', 'vassign' => 'assign_driver',
            'passign' => 'assign_driver', 'approved' => 'driver_approval_status', 'is_conductor' => false,
            'name' => 'name', 'mobile' => 'contact_number', 'prev' => ['prev_driver_id', 'prev_vehicle_id'],
            'counts' => ['vehicle_driver_max_count', 'curr_driver_count', 'max_driver_allowed'],
            // CI3: a driver's continues are counted (office staff may continue one once)
            'continue_count' => 'continue_count',
            'documents' => [
                'dl_document' => ['Driving licence', 'driver/dl_document', false],
                'adhaar_document' => ['Aadhaar', 'driver/adhaar_document', false],
                'police_verification_document' => ['Police verification', 'driver/police_verification_document', false],
                'driver_performa' => ['Driver performa', 'driver/driver_performa', false],
                'gate_entry' => ['Gate entry', 'driver/gate_entry', false],
                'any_other_driver_document' => ['Photo', 'driver/any_other_driver_document', true],
            ],
            'pdf_only' => ['dl_document', 'adhaar_document'],
        ],
    ];

    /** @return array<string, mixed> */
    public static function type(string $type): array
    {
        return self::TYPES[$type] ?? abort(404);
    }

    public function record(string $type, int $id): ?object
    {
        $t = self::type($type);

        return DB::table($t['table'])->where($t['pk'], $id)->first();
    }

    /** CI3 is_discontinued: status 0 and not deleted. */
    public static function isDiscontinued(object $row): bool
    {
        return (int) $row->status === 0 && empty($row->is_deleted);
    }

    /**
     * The pending request of a person; one whose person was discontinued again after it was raised is cancelled
     * (CI3 pending_request), or only left out with $cancelStale false (a page being shown writes nothing).
     */
    public function pending(string $type, int $id, bool $cancelStale = true): ?object
    {
        $req = DB::table('continue_request')->where('entity_type', $type)->where('entity_id', $id)->where('status', self::PENDING)->orderByDesc('id')->first();
        if ($req === null) {
            return null;
        }
        $row = $this->record($type, $id);
        $stale = $row === null || (int) $row->status !== 1
            || (! empty($row->discontinue_date) && ! str_starts_with((string) $row->discontinue_date, '0000') && strtotime((string) $row->discontinue_date) > strtotime((string) $req->requested_at));
        if ($stale) {
            if ($cancelStale) {
                DB::table('continue_request')->where('id', $req->id)->update(['status' => self::CANCELLED, 'status_remarks' => 'Record discontinued again before approval']);
            }

            return null;
        }

        return $req;
    }

    /** @return object|null the person's newest request, whatever its status (the panel on the person's page) */
    public function latest(string $type, int $id): ?object
    {
        return DB::table('continue_request')->where('entity_type', $type)->where('entity_id', $id)->orderByDesc('id')->first();
    }

    /** Every discontinue path (CI3 cancel_pending): a pending request must never come back if the person is continued later. */
    public function cancelPending(string $type, int $id, string $reason = 'Record discontinued before approval'): void
    {
        DB::table('continue_request')->where('entity_type', $type)->where('entity_id', $id)->where('status', self::PENDING)
            ->update(['status' => self::CANCELLED, 'status_remarks' => $reason]);
    }

    /** An admin cancels a pending request (its vehicle is gone): the person can then be approved without it. */
    public function cancel(int $requestId, int $by): bool
    {
        // D1: who raised a request may not cancel it either (cancel, then approve alone, would undo C2)
        $raisedBy = DB::table('continue_request')->where('id', $requestId)->value('requested_by');
        if ($raisedBy !== null && (int) $raisedBy === $by) {
            throw new ContinueRefused('You raised this continue request, so another person cancels or approves it.');
        }
        $remarks = 'Cancelled by '.($this->staffName($by) ?? '#'.$by).' on '.now()->format('d-m-Y H:i');

        return DB::table('continue_request')->where('id', $requestId)->where('status', self::PENDING)
            ->update(['status' => self::CANCELLED, 'status_remarks' => $remarks]) > 0;
    }

    /**
     * New: free vehicles of the person's academies (CI3 person_new_options); Replace: active, approved people of the
     * same type on a vehicle there (person_replace_options). $scope: the caller's academies (null: all). $target
     * limits the result to one option (to check a choice).
     *
     * @param  list<int>|null  $scope
     * @return list<array<string, mixed>>
     */
    public function options(string $type, object $row, string $mode, ?array $scope, ?int $target = null): array
    {
        $t = self::type($type);
        $self = (int) $row->{$t['pk']};
        $academies = $scope === null ? [(int) $row->academy_id] : array_values(array_intersect([(int) $row->academy_id], $scope));

        if ($mode === 'replace') {
            return DB::table('vehicle as v')->join($t['table'].' as p', 'p.'.$t['pk'], '=', 'v.'.$t['vcol'])
                ->where('v.vehicle_type', $t['vtype'])->where('v.status', 1)->where('v.'.$t['vassign'], 1)
                ->where('p.status', 1)->where('p.'.$t['approved'], 1)->where('p.'.$t['pk'], '!=', $self)
                ->whereNotIn('p.'.$t['pk'], $this->reserved($type, 'replace_entity_id', $self))
                ->whereNotIn('v.vehicle_id', $this->reserved($type, 'target_vehicle_id', $self))
                ->whereIn('p.academy_id', $academies)
                ->when($target !== null, fn ($q) => $q->where('p.'.$t['pk'], $target))
                ->orderBy('p.'.$t['name'])->orderBy('p.'.$t['pk'])->orderBy('v.vehicle_id')
                ->get(['p.'.$t['pk'].' as id', 'p.'.$t['name'].' as name', 'p.'.$t['mobile'].' as mobile', 'v.vehicle_id', 'v.rc_number'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name, 'mobile' => (string) $r->mobile, 'vehicle_id' => (int) $r->vehicle_id, 'rc_number' => (string) $r->rc_number])
                ->all();
        }

        // free = nobody linked, link switched off, the linked person not active, or already this person
        return DB::table('vehicle as v')->leftJoin($t['table'].' as p', 'p.'.$t['pk'], '=', 'v.'.$t['vcol'])
            ->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->where(fn ($q) => $q->whereNull('v.'.$t['vcol'])->orWhere('v.'.$t['vcol'], 0)->orWhere('v.'.$t['vassign'], 0)
                ->orWhereNull('p.'.$t['pk'])->orWhere('p.status', '!=', 1)->orWhere('v.'.$t['vcol'], $self))
            ->where('v.vehicle_type', $t['vtype'])->where('v.status', 1)->where('v.hold_type', 0)
            ->whereNotIn('v.vehicle_id', $this->reserved($type, 'target_vehicle_id', $self))
            ->whereIn('v.academy_id', $academies)
            ->when($t['is_conductor'], fn ($q) => $q->whereIn('v.vehicle_sub_type', self::CONDUCTOR_SUB_TYPES))
            ->when($target !== null, fn ($q) => $q->where('v.vehicle_id', $target))
            ->orderBy('v.rc_number')->orderBy('v.vehicle_id')
            ->get(['v.vehicle_id', 'v.rc_number', 'c.category_name'])
            ->map(fn ($r) => ['vehicle_id' => (int) $r->vehicle_id, 'rc_number' => (string) $r->rc_number, 'sub_type_name' => $r->category_name])
            ->all();
    }

    /**
     * CI3 prepare + submit: the person is back (status 1) with approvals reset, the new documents and no stale
     * "previous" links; an older pending request is cancelled; a vehicle the person is still linked to is freed
     * (logged); the request is stored pending.
     *
     * @param  array{mode: string, target: ?int}  $choice
     * @param  list<int>|null  $scope  the caller's academies (null: all)
     * @param  array<string, string>  $files  document column => stored file name (every document of the type)
     * @return int the request id
     */
    public function submit(string $type, object $row, int $actorId, array $choice, string $remarks, array $files, ?array $scope = null): int
    {
        $t = self::type($type);
        $id = (int) $row->{$t['pk']};
        if (! self::isDiscontinued($row)) {
            throw new ContinueRefused('This '.$type.' is not discontinued.');
        }
        $mode = in_array($choice['mode'] ?? null, ['new', 'replace'], true) ? $choice['mode'] : throw new ContinueRefused('Choose New or Replace.');
        $target = (int) ($choice['target'] ?? 0) ?: throw new ContinueRefused($mode === 'replace' ? 'Choose who is replaced.' : 'Choose the vehicle.');
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw new ContinueRefused('The remarks are required.');
        }
        if (array_keys($files) != array_keys($t['documents'])) {
            throw new ContinueRefused('All documents are required.');
        }

        // C5: one submit at a time, so two requests cannot reserve the same vehicle or person (the reservations are plain reads)
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 10) AS got', [self::SUBMIT_LOCK])->got !== 1) {
            throw new ContinueRefused('Another continue request is being saved; try again in a moment.');
        }
        try {
            return $this->store($type, $t, $id, $mode, $target, $actorId, $remarks, $files, $scope);
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [self::SUBMIT_LOCK]);
        }
    }

    /** submit()'s writes, in one transaction, under SUBMIT_LOCK. */
    private function store(string $type, array $t, int $id, string $mode, int $target, int $actorId, string $remarks, array $files, ?array $scope): int
    {
        return DB::transaction(function () use ($type, $t, $id, $mode, $target, $actorId, $remarks, $files, $scope) {
            // the choice is checked under the person's row lock, so two submits at once cannot both pass
            $locked = DB::table($t['table'])->where($t['pk'], $id)->lockForUpdate()->first();
            if ($locked === null || ! self::isDiscontinued($locked)) {
                throw new ContinueRefused('This '.$type.' is not discontinued any more: it may already have been continued.');
            }
            $match = $this->options($type, $locked, $mode, $scope, $target);
            if ($match === []) {
                throw new ContinueRefused('The chosen '.($mode === 'replace' ? 'person' : 'vehicle').' is no longer offered. Choose again.');
            }
            $now = now()->format('Y-m-d H:i:s');

            DB::table('continue_request')->where('entity_type', $type)->where('entity_id', $id)->where('status', self::PENDING)
                ->update(['status' => self::CANCELLED, 'status_remarks' => 'Replaced by a new continue request']);

            $oldDocuments = array_map(fn ($column) => $locked->{$column}, array_combine(array_keys($files), array_keys($files)));
            DB::table($t['table'])->where($t['pk'], $id)->where('status', 0)->update($files + ['status' => 1, $t['approved'] => 0]
                + array_fill_keys($t['prev'], null));

            // a contract discontinue leaves the person linked to their old vehicle: free it so they are not back on it before approval
            foreach (DB::table('vehicle')->where('vehicle_type', $t['vtype'])->where($t['vcol'], $id)->get(['vehicle_id', 'academy_id', 'zone_id']) as $old) {
                $this->unassign($type, $id, $old, $actorId, $now);
            }
            if (isset($t['continue_count'])) {
                DB::table($t['table'])->where($t['pk'], $id)->increment($t['continue_count']);
            }

            return (int) DB::table('continue_request')->insertGetId([
                'entity_type' => $type, 'entity_id' => $id, 'mode' => $mode,
                'replace_entity_id' => $mode === 'replace' ? $target : null,
                'target_route_id' => null,
                'target_vehicle_id' => $mode === 'replace' ? $match[0]['vehicle_id'] : $target,
                'academy_id' => (int) $locked->academy_id ?: null,
                'previous_snapshot' => json_encode($this->previous($locked), JSON_UNESCAPED_UNICODE),
                'old_documents' => json_encode($oldDocuments, JSON_UNESCAPED_UNICODE),
                'remarks' => $remarks, 'status' => self::PENDING, 'requested_by' => $actorId, 'requested_at' => $now,
            ], 'id');
        });
    }

    /**
     * CI3 apply, at final approval inside the approver's transaction (which must hold LegacyIds' lock on the type's
     * count table: a first assignment of a vehicle adds its row). Assigns the chosen vehicle and takes the replaced
     * person off. Returns null when done or nothing is pending, else why approval must be refused.
     */
    public function apply(string $type, int $id, int $by): ?string
    {
        $req = $this->pending($type, $id);
        if ($req === null) {
            return null;
        }
        // lock the request so two approvals at the same moment cannot both apply it
        $locked = DB::table('continue_request')->where('id', $req->id)->lockForUpdate()->first();
        if ($locked === null || (int) $locked->status !== self::PENDING) {
            return null;
        }
        // C2: a second person approves what someone asked for
        if ((int) $locked->requested_by === $by) {
            return 'You raised this continue request, so another person approves it.';
        }
        $t = self::type($type);
        $row = $this->record($type, $id);
        $person = (int) $row->{$t['pk']};
        $vehicleId = (int) $req->target_vehicle_id;
        $now = now()->format('Y-m-d H:i:s');
        // FOR UPDATE: a parallel approval aimed at the same vehicle waits and then sees the new link
        $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->lockForUpdate()
            ->first(['vehicle_id', 'rc_number', 'academy_id', 'zone_id', 'status', $t['vcol'].' as linked', $t['vassign'].' as assigned']);
        $rc = $vehicle?->rc_number ?? '#'.$vehicleId;

        if ($req->mode === 'replace') {
            if ($vehicle === null || (int) $vehicle->status !== 1 || (int) $vehicle->linked !== (int) $req->replace_entity_id || (int) $vehicle->assigned !== 1) {
                return 'Continue request: the person being replaced is no longer on vehicle '.$rc.'.';
            }
            // C4: still offered as at submit (an approved person of this person's academy, as it is now, on that vehicle)
            $still = $this->options($type, $row, 'replace', null, (int) $req->replace_entity_id);
            if (! collect($still)->contains('vehicle_id', $vehicleId)) {
                return 'Continue request: the person being replaced on '.$rc.' is no longer an approved '.$type.' of this '.$type."'s academy.";
            }
            $this->unassign($type, (int) $req->replace_entity_id, $vehicle, $by, $now);
        } elseif ($this->options($type, $row, 'new', null, $vehicleId) === []) {
            return 'Continue request: vehicle '.$rc.' is no longer free.';
        } elseif ((int) $vehicle->linked > 0 && (int) $vehicle->linked !== $person) {
            // a discontinued (inactive) person is still linked to the free vehicle: unlink them properly
            $this->unassign($type, (int) $vehicle->linked, $vehicle, $by, $now);
        }

        // the person may still be linked to an old vehicle (a contract discontinue does not unassign)
        foreach (DB::table('vehicle')->where('vehicle_type', $t['vtype'])->where($t['vcol'], $person)->where('vehicle_id', '!=', $vehicleId)->get(['vehicle_id', 'academy_id', 'zone_id']) as $other) {
            $this->unassign($type, $person, $other, $by, $now);
        }

        DB::table('vehicle')->where('vehicle_id', $vehicleId)->update([$t['vcol'] => $person, $t['vassign'] => 1]);
        DB::table($t['table'])->where($t['pk'], $person)->update([$t['passign'] => 1]);
        if ($t['vtype'] === 2) {
            $this->bumpAssignCount($type, $vehicleId, $now);
        }
        DB::table('continue_request')->where('id', $req->id)->where('status', self::PENDING)
            ->update(['status' => self::APPLIED, 'status_remarks' => null, 'applied_by' => $by, 'applied_at' => $now]);

        return null;
    }

    /**
     * Takes a person off a vehicle as CI3's web un-assign does: the vehicle's link cleared, the person's flag dropped
     * when no other vehicle still has them, a vehicle_academy log row (logtype 3 conductor, 2 driver).
     */
    public function unassign(string $type, int $person, object $vehicle, int $by, ?string $now = null): void
    {
        $t = self::type($type);
        $now ??= now()->format('Y-m-d H:i:s');
        DB::table('vehicle')->where('vehicle_id', $vehicle->vehicle_id)->update([$t['vcol'] => 0, $t['vassign'] => 0]);
        $still = DB::table('vehicle')->where('vehicle_type', $t['vtype'])->where($t['vcol'], $person)->where($t['vassign'], 1)->exists();
        if (! $still) {
            DB::table($t['table'])->where($t['pk'], $person)->update([$t['passign'] => 0]);
        }
        DB::table('vehicle_academy')->insert([
            'vehicle_id' => $vehicle->vehicle_id, 'vehicle_type' => $t['vtype'], 'zone_id' => $vehicle->zone_id, 'academy_id' => $vehicle->academy_id,
            'logtype' => $t['is_conductor'] ? 3 : 2, ($t['is_conductor'] ? 'conductor_id' : 'driver_id') => $person,
            'created_by' => $by, 'status' => 1, 'added_date' => $now,
        ]);
    }

    /**
     * vehicle_conductor_max_count / vehicle_driver_max_count as CI3 keeps them (saveassignconductor, bump_assign_count):
     * a new row counts 1 of 4; a row older than a year starts again at 1. The table has no AUTO_INCREMENT: call inside
     * LegacyIds::transaction() with the table listed.
     */
    public function bumpAssignCount(string $type, int $vehicleId, ?string $now = null): void
    {
        [$table, $count, $max] = self::type($type)['counts'];
        $now ??= now()->format('Y-m-d H:i:s');
        $row = DB::table($table)->where('vehicle_id', $vehicleId)->orderBy('id')->lockForUpdate()->first(['id', 'added_date']);
        if ($row === null) {
            DB::table($table)->insert(['id' => LegacyIds::next($table, 'id'), 'vehicle_id' => $vehicleId, $count => 1, $max => 4, 'added_date' => $now]);
        } elseif (strtotime((string) $row->added_date) < strtotime('-1 year', now()->getTimestamp())) {
            DB::table($table)->where('id', $row->id)->update([$count => 1, 'updated_date' => $now, 'added_date' => $now]);
        } else {
            // safe-sql: $count is a fixed column name from TYPES, never input
            DB::table($table)->where('id', $row->id)->update([$count => DB::raw($count.' + 1'), 'updated_date' => $now]);
        }
    }

    /**
     * CI3 describe: the lines of the panel on the person's page.
     *
     * @return array<string, string>
     */
    public function describe(object $req): array
    {
        $prev = json_decode((string) $req->previous_snapshot, true) ?: [];
        $date = ! empty($prev['discontinue_date']) ? date('d-m-Y', strtotime($prev['discontinue_date'])) : null;
        $lines = ['Left' => trim(($prev['reason'] ?? null ?: 'No reason recorded').($date ? ' ('.$date.')' : ''))];
        if (! empty($prev['remarks'])) {
            $lines['Discontinue remarks'] = (string) $prev['remarks'];
        }
        $rc = DB::table('vehicle')->where('vehicle_id', $req->target_vehicle_id)->value('rc_number') ?? '#'.$req->target_vehicle_id;
        if ($req->mode === 'replace') {
            $t = self::type($req->entity_type);
            $name = DB::table($t['table'])->where($t['pk'], $req->replace_entity_id)->value($t['name']) ?? '#'.$req->replace_entity_id;
            $lines['Replace'] = $name.' on vehicle '.$rc;
        } else {
            $lines['New'] = 'Vehicle '.$rc;
        }
        $who = DB::table('staff as s')->leftJoin('roles as r', 'r.id', '=', 's.role_id')->where('s.staff_id', $req->requested_by)->first(['s.staff_id', 'r.role_name']);
        $name = $this->staffName((int) $req->requested_by);
        $lines['Requested by'] = ($name !== null ? $name.($who?->role_name ? ' ('.$who->role_name.')' : '') : 'Staff #'.$req->requested_by)
            .', '.date('d-m-Y H:i', strtotime((string) $req->requested_at));
        $lines['Continue remarks'] = (string) $req->remarks;

        return $lines;
    }

    /** @return array{reason_id: null, reason: ?string, remarks: null, discontinue_date: ?string} why and when the person left (CI3 previous) */
    public function previous(object $row): array
    {
        $date = $row->discontinue_date ?? null;
        $day = ! empty($date) && ! str_starts_with((string) $date, '0000') && strtotime((string) $date) ? date('Y-m-d', strtotime((string) $date)) : null;

        return ['reason_id' => null, 'reason' => trim((string) ($row->discontinue_reason ?? '')) !== '' ? (string) $row->discontinue_reason : null, 'remarks' => null, 'discontinue_date' => $day];
    }

    /** Vehicles or people claimed by OTHER pending requests of active people of the type (CI3 reserved_sql). */
    private function reserved(string $type, string $column, int $exclude): Builder
    {
        $t = self::type($type);

        return DB::table('continue_request as cr')->join($t['table'].' as x', fn ($j) => $j->on('x.'.$t['pk'], '=', 'cr.entity_id')->where('x.status', 1))
            ->where('cr.entity_type', $type)->where('cr.status', self::PENDING)->whereNotNull('cr.'.$column)->where('cr.entity_id', '!=', $exclude)
            ->select('cr.'.$column);
    }

    /** CI3 staff_name_sql: "First Last", else the name, else the username. */
    private function staffName(int $staffId): ?string
    {
        $s = DB::table('staff')->where('staff_id', $staffId)->first(['first_name', 'last_name', 'username']);
        if ($s === null) {
            return null;
        }
        $name = trim(($s->first_name ?? '').' '.($s->last_name ?? ''));

        return $name !== '' ? $name : ((string) $s->username ?: null);
    }
}
