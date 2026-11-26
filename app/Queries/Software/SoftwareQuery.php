<?php

namespace App\Queries\Software;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Reads for Software Management (CI3 Software::*_listing). Same rows and order as CI3; ties broken by id, newest first. */
final class SoftwareQuery
{
    public const PER_PAGE = 25;

    /** CI3 roles_listing: active roles, newest added first; plus how many active staff hold each role. */
    public function roles(string $search = ''): Builder
    {
        return DB::table('roles as r')
            ->select('r.id', 'r.role_name', 'r.slug', 'r.added_date')
            ->selectSub(DB::table('staff')->selectRaw('count(*)')->whereColumn('staff.role_id', 'r.id')->where('staff.status', 1), 'staff_count')
            ->where('r.status', '1')
            ->when(trim($search) !== '', fn ($q) => $q->where('r.role_name', 'like', self::like($search)))
            ->orderByDesc('r.added_date')
            ->orderByDesc('r.id');
    }

    /** CI3 banks_listing: every bank, by name A to Z. */
    public function banks(string $search = ''): Builder
    {
        return DB::table('banks')
            ->select('id', 'bank_name', 'bank_alias_name', 'created_date')
            ->when(trim($search) !== '', fn ($q) => $q->where('bank_name', 'like', self::like($search)))
            ->orderBy('bank_name')
            ->orderBy('id');
    }

    /** CI3 broker_listing: active brokers, newest added first; with the real mobile from lv_broker_phones. */
    public function brokers(string $search = ''): Builder
    {
        return DB::table('brokers as b')
            ->leftJoin(\App\Services\Software\BrokerCatalog::PHONES.' as p', 'p.broker_id', '=', 'b.broker_id')
            ->select('b.broker_id', 'b.name', 'b.mobile_number', 'b.email', 'b.added_date', 'p.mobile as real_mobile')
            ->where('b.status', 1)
            ->when(trim($search) !== '', fn ($q) => $q->where('b.name', 'like', self::like($search)))
            ->orderByDesc('b.added_date')
            ->orderByDesc('b.broker_id');
    }

    public static function like(string $search): string
    {
        return '%'.addcslashes(trim($search), '%_\\').'%';
    }
}
