<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Runs some queries over a utf8mb4 connection, then goes back to the app's utf8 (CI3's _set_utf8mb4 in Notification):
 * for the few legacy tables that store emoji (whatsapp_bulk_message_logs). Other tables stay utf8, so text going into
 * them is still checked with StorableText.
 */
final class Utf8mb4
{
    public static function run(callable $work): mixed
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_general_ci');
        try {
            return $work();
        } finally {
            $pdo->exec("SET NAMES '".config('database.connections.mysql.charset', 'utf8')."' COLLATE '".config('database.connections.mysql.collation', 'utf8_general_ci')."'");
        }
    }
}
