<?php

namespace App\Services\Installments;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Advance reasons (CI3 Installments::save_reason, delete_reason): a type and a text; one an advance uses is not deleted (IN3). */
final class Reasons
{
    public const TYPES = ['staff' => 'Staff', 'vendor' => 'Vendor', 'agency' => 'Agency'];

    public function add(string $type, string $reason, int $by): int
    {
        return (int) DB::table('installment_reasons')->insertGetId(['reason' => trim($reason), 'type' => $type, 'created_by' => $by]);
    }

    public function delete(int $id): void
    {
        $uses = DB::table('installments')->where('reason_id', $id)->count();
        if ($uses > 0) {
            throw new AdvanceRefused('This reason is used by '.$uses.' '.Str::plural('advance', $uses).' and cannot be deleted.');
        }
        DB::table('installment_reasons')->where('id', $id)->delete();
    }
}
