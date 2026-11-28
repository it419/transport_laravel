<?php

namespace App\Services\Assets;

use App\Queries\Assets\AssetQuery;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Asset Management stock writes, in CI3's row shapes (asset_inventory + asset_inventory_history), each in one
 * transaction with the rows it changes locked:
 * - add / edit a stock row (CI3 save_ / update_asset_inventory): one row per academy and asset; the creator is kept;
 *   the quantity changes only while nothing moved (CI3 rewrote it with no history line);
 * - delete (AS3): only while the row has just its first line and took no part in a shift;
 * - receive (CI3 save_receive_asset): adds to the academy's row for each asset (the first active one) or creates it;
 * - move (CI3 save_inventory_history): receive, scrap or shift from the row's real quantity, never below zero (AS2);
 *   a shift adds the same quantity to the receiving academy's row and links both lines (AS1).
 *
 * Locking: asset_inventory has only its primary key, so "SELECT … WHERE academy_id … FOR UPDATE" would lock the whole
 * table. Every write first takes a short application lock per academy it touches (in id order, so two shifts between
 * the same academies queue instead of deadlocking), then finds rows with plain reads and locks them by id; a deadlock
 * that still happens is retried.
 */
class Stock
{
    public const TRANSFERS = 'lv_asset_transfers';

    private const ACTION = ['receive' => 1, 'scrap' => 2, 'shift' => 3];

    /** M10: how long a held academy lock lasts (longer than any import) and how long a writer waits for it. */
    private const LOCK_SECONDS = 300;

    private const WAIT_SECONDS = 30;

    /** M9: the most an academy's row may hold (the history's balance is a whole-number column; the forms allow this much per move). */
    public const MAX_BALANCE = 9999999.99;

    private const ATTEMPTS = 3;

    public function __construct(private readonly AssetQuery $query) {}

    /** @param array<string, mixed> $f academy_id, asset_type_id, asset_id, asset_unit_id, room, quantity, cost, date */
    public function create(array $f, int $by): int
    {
        return $this->locked([(int) $f['academy_id']], fn () => DB::transaction(function () use ($f, $by) {
            $this->refuseDuplicate($f, null);
            $quantity = (float) $f['quantity'];
            $id = (int) DB::table('asset_inventory')->insertGetId([
                'academy_id' => (int) $f['academy_id'], 'asset_type_id' => (int) $f['asset_type_id'], 'asset_id' => (int) $f['asset_id'],
                'asset_unit_id' => (int) ($f['asset_unit_id'] ?? 0), // no unit: 0, as CI3 stored its empty field (the column cannot be NULL)
                'room' => trim((string) ($f['room'] ?? '')), 'quantity' => $quantity, 'cost' => trim((string) $f['cost']), 'action_type_id' => '1',
                'created_by' => (string) $by, 'added_date' => now()->format('Y-m-d H:i:s'), 'updated_date' => self::day($f['date'] ?? null), 'status' => 1,
            ], 'asset_inventory_id');
            DB::table('asset_inventory_history')->insert([
                'asset_inventory_id' => $id, 'academy_id' => (int) $f['academy_id'], 'opening' => 0, 'balance' => $quantity, 'action_type_id' => 1,
                'cost' => self::cost($f['cost']), 'action_value' => 0, 'created_by' => $by, 'added_date' => now()->format('Y-m-d H:i:s'),
                'updated_date' => '0000-00-00 00:00:00', 'status' => 1,
            ]);

            return $id;
        }, self::ATTEMPTS));
    }

    /** @param array<string, mixed> $f */
    public function update(int $id, array $f, int $by): void
    {
        $academyNow = $this->academyOf($id);
        $this->locked([$academyNow, (int) $f['academy_id']], fn () => DB::transaction(function () use ($id, $f) {
            $row = $this->lock($id);
            $this->refuseDuplicate($f, $id);
            $quantity = (float) $f['quantity'];
            $moved = $this->moved($id);
            if ($moved && abs(round($quantity, 2) - round((float) $row->quantity, 2)) > 0.001) {
                throw new StockRefused('This stock has moved since it was added; change its quantity with Receive, Scrap or Shift.');
            }
            // M7: its history belongs to this academy and asset
            if ($moved && ((int) $f['academy_id'] !== (int) $row->academy_id || (int) $f['asset_id'] !== (int) $row->asset_id || (int) $f['asset_type_id'] !== (int) $row->asset_type_id)) {
                throw new StockRefused('This stock has moved since it was added, so its academy and asset stay; use Shift to move it to another academy.');
            }
            DB::table('asset_inventory')->where('asset_inventory_id', $id)->update([
                'academy_id' => (int) $f['academy_id'], 'asset_type_id' => (int) $f['asset_type_id'], 'asset_id' => (int) $f['asset_id'],
                'asset_unit_id' => (int) ($f['asset_unit_id'] ?? 0), 'room' => trim((string) ($f['room'] ?? '')), 'cost' => trim((string) $f['cost'])]
                + ($moved ? [] : ['quantity' => $quantity]) // a moved row keeps its quantity exactly (a few have more than 2 decimals)
                + (! empty($f['date']) ? ['updated_date' => self::day($f['date'])] : []));
            if (! $moved) { // its only line follows the row, so the history stays true
                $line = DB::table('asset_inventory_history')->where('asset_inventory_id', $id)->first();
                DB::table('asset_inventory_history')->where('asset_inventory_id', $id)->update(['academy_id' => (int) $f['academy_id'], 'balance' => $quantity,
                    'cost' => self::cost($f['cost'])] + ($line && (float) $line->action_value != 0.0 ? ['action_value' => $quantity] : []));
            }
        }, self::ATTEMPTS));
    }

    /** AS3: only while the row has just its first line and took no part in a shift; otherwise Scrap. */
    public function delete(int $id): void
    {
        $this->locked([$this->academyOf($id)], fn () => DB::transaction(function () use ($id) {
            $this->lock($id);
            if ($this->moved($id)) {
                throw new StockRefused('This stock has moved since it was added, so it is kept with its history; use Scrap to write it off.');
            }
            DB::table('asset_inventory_history')->where('asset_inventory_id', $id)->delete();
            DB::table('asset_inventory')->where('asset_inventory_id', $id)->delete();
        }, self::ATTEMPTS));
    }

    /**
     * CI3 save_receive_asset: each line adds its quantity to the academy's row for that asset (the first active one) and
     * replaces its cost, or creates the row; one "Received" line each with the date and remarks.
     *
     * @param  list<array<string, mixed>>  $lines  asset_type_id, asset_id, quantity, cost, remarks?, room?
     */
    public function receive(int $academy, ?string $date, array $lines, int $by): void
    {
        $this->receiveMany([$academy => $lines], $date, $by);
    }

    /**
     * Receipts for several academies in one transaction (the import), every academy locked first.
     *
     * @param  array<int, list<array<string, mixed>>>  $byAcademy
     */
    public function receiveMany(array $byAcademy, ?string $date, int $by): void
    {
        $this->locked(array_keys($byAcademy), fn () => DB::transaction(function () use ($byAcademy, $date, $by) {
            foreach ($byAcademy as $academy => $lines) {
                foreach ($lines as $line) {
                    $this->addTo((int) $academy, (int) $line['asset_type_id'], (int) $line['asset_id'], (float) $line['quantity'], (string) $line['cost'],
                        trim((string) ($line['remarks'] ?? '')), $date, $by, trim((string) ($line['room'] ?? '')));
                }
            }
        }, self::ATTEMPTS));
    }

    /**
     * CI3 save_inventory_history, from the row's real quantity (CI3 used the quantity the page was opened with):
     * receive adds, scrap takes away, shift takes away here and adds at $toAcademy (AS1); never below zero (AS2).
     *
     * @param  'receive'|'scrap'|'shift'  $action
     */
    public function move(int $id, string $action, string $value, string $cost, ?string $date, string $remarks, ?int $toAcademy, int $by): void
    {
        $code = self::ACTION[$action] ?? throw new StockRefused('Choose Receive, Scrap or Shift.');
        $academies = array_filter([$this->academyOf($id), $action === 'shift' ? $toAcademy : null]);
        $this->locked($academies, fn () => DB::transaction(function () use ($id, $action, $code, $value, $cost, $date, $remarks, $toAcademy, $by) {
            $row = $this->lock($id);
            $quantity = (float) $value;
            if ($quantity <= 0) {
                throw new StockRefused('Enter a quantity above zero.');
            }
            if ($action === 'shift' && ($toAcademy === null || $toAcademy === (int) $row->academy_id)) {
                throw new StockRefused('Choose another academy to shift to.');
            }
            $opening = (float) $row->quantity;
            if ($action !== 'receive' && $quantity > $opening + 0.0001) {
                throw new StockRefused('There are only '.self::show($opening).' in stock; '.($action === 'scrap' ? 'scrap' : 'shift').' at most that.');
            }
            $balance = round($action === 'receive' ? $opening + $quantity : $opening - $quantity, 2);
            self::refuseOverMax($balance);
            $fromLine = $this->line($id, (int) $row->academy_id, $code, $opening, $quantity, $balance, $cost, trim($remarks), $date, $by);
            DB::table('asset_inventory')->where('asset_inventory_id', $id)->update(['quantity' => $balance, 'cost' => trim($cost)]);

            if ($action === 'shift') {
                $fromName = $this->query->academyNames([(int) $row->academy_id])[(int) $row->academy_id] ?? 'another academy';
                // M5: a shift keeps the receiving row's own cost
                [$toStock, $toLine] = $this->addTo($toAcademy, (int) $row->asset_type_id, (int) $row->asset_id, $quantity, $cost, 'Shifted from '.$fromName, $date, $by, '', keepCost: true);
                DB::table(self::TRANSFERS)->insert([
                    'asset_id' => (int) $row->asset_id, 'from_academy_id' => (int) $row->academy_id, 'to_academy_id' => $toAcademy,
                    'from_stock_id' => $id, 'to_stock_id' => $toStock, 'from_history_id' => $fromLine, 'to_history_id' => $toLine,
                    'quantity' => $quantity, 'created_by' => $by, 'created_at' => now()->format('Y-m-d H:i:s'),
                ]);
            }
        }, self::ATTEMPTS));
    }

    /** Whether the row has moved since it was added: more than its first line, or part of a shift (its receiving row has one line). */
    public function moved(int $id): bool
    {
        return DB::table('asset_inventory_history')->where('asset_inventory_id', $id)->count() > 1
            || DB::table(self::TRANSFERS)->where('from_stock_id', $id)->orWhere('to_stock_id', $id)->exists();
    }

    /** @return array{0: int, 1: int} the stock row and the new history line */
    private function addTo(int $academy, int $type, int $asset, float $quantity, string $cost, string $remarks, ?string $date, int $by, string $room, bool $keepCost = false): array
    {
        // a plain read under the academy lock, then the row locked by its id (never a table-wide scan lock)
        $found = DB::table('asset_inventory')->where('academy_id', $academy)->where('asset_id', $asset)->where('status', 1)
            ->orderBy('asset_inventory_id')->value('asset_inventory_id');
        $row = $found === null ? null : DB::table('asset_inventory')->where('asset_inventory_id', (int) $found)->lockForUpdate()->first();
        $opening = $row ? (float) $row->quantity : 0.0;
        $balance = round($opening + $quantity, 2);
        self::refuseOverMax($balance);
        if ($row !== null && $keepCost) {
            $cost = (string) $row->cost;
        }
        if ($row === null) {
            $stock = (int) DB::table('asset_inventory')->insertGetId([
                'academy_id' => $academy, 'asset_type_id' => $type, 'asset_id' => $asset, 'asset_unit_id' => 0, 'room' => $room, 'quantity' => $balance,
                'cost' => trim($cost), 'action_type_id' => '1', 'status' => 1, 'created_by' => (string) $by, 'added_date' => now()->format('Y-m-d H:i:s'),
            ], 'asset_inventory_id');
        } else {
            $stock = (int) $row->asset_inventory_id;
            DB::table('asset_inventory')->where('asset_inventory_id', $stock)->update(['quantity' => $balance, 'cost' => trim($cost)]);
        }

        return [$stock, $this->line($stock, $academy, 1, $opening, $quantity, $balance, $cost, $remarks, $date, $by)];
    }

    private static function refuseOverMax(float $balance): void
    {
        if ($balance > self::MAX_BALANCE) {
            throw new StockRefused('That would take the stock above 9,999,999.99, the most a row can hold.');
        }
    }

    private function line(int $stock, int $academy, int $action, float $opening, float $value, float $balance, string $cost, string $remarks, ?string $date, int $by): int
    {
        return (int) DB::table('asset_inventory_history')->insertGetId([
            'asset_inventory_id' => $stock, 'academy_id' => $academy, 'opening' => $opening, 'balance' => $balance, 'action_type_id' => $action,
            'action_value' => $value, 'cost' => self::cost($cost), 'remarks' => $remarks, 'created_by' => $by, 'added_date' => now()->format('Y-m-d H:i:s'),
            'updated_date' => self::day($date), 'status' => 1,
        ], 'asset_inventory_history_id');
    }

    /**
     * Runs $work holding one application lock per academy, taken in id order so writers queue instead of deadlocking.
     *
     * @param  list<int>  $academies
     */
    private function locked(array $academies, callable $work): mixed
    {
        $ids = array_values(array_unique(array_map('intval', $academies)));
        sort($ids);
        $held = [];
        try {
            foreach ($ids as $academy) {
                $lock = Cache::lock('asset-stock:'.$academy, self::LOCK_SECONDS);
                $lock->block(self::WAIT_SECONDS);
                $held[] = $lock;
            }

            return $work();
        } finally {
            foreach (array_reverse($held) as $lock) {
                $lock->release();
            }
        }
    }

    private function academyOf(int $id): int
    {
        return (int) (DB::table('asset_inventory')->where('asset_inventory_id', $id)->where('status', 1)->value('academy_id') ?? throw new RecordNotFoundException);
    }

    private function lock(int $id): object
    {
        return DB::table('asset_inventory')->where('asset_inventory_id', $id)->where('status', 1)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
    }

    /** CI3's rule: one row per academy, asset type and asset (a plain read: the academy lock keeps two adds of the same row apart). @param array<string, mixed> $f */
    private function refuseDuplicate(array $f, ?int $except): void
    {
        $exists = DB::table('asset_inventory')->where('academy_id', (int) $f['academy_id'])->where('asset_id', (int) $f['asset_id'])
            ->where('asset_type_id', (int) $f['asset_type_id'])->when($except !== null, fn ($q) => $q->where('asset_inventory_id', '!=', $except))->exists();
        if ($exists) {
            throw new StockRefused('This academy already has this asset in its stock; open that row to receive more.');
        }
    }

    /** The form's date, or CI3's empty date (its blank date field stored as the zero date; the column is NOT NULL). */
    private static function day(?string $date): string
    {
        return $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date.' 00:00:00' : '0000-00-00 00:00:00';
    }

    /** History cost is an int column in CI3. */
    private static function cost(mixed $cost): int
    {
        return (int) round((float) $cost);
    }

    private static function show(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
