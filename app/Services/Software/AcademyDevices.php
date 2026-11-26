<?php

namespace App\Services\Software;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Which biometric devices belong to each academy (port of the live CI3 AcademyDeviceModel, 2026-11-17).
 *
 * academy.academy_code holds a comma-separated list of <attendance db>.devices.DeviceId values (set on Software
 * Management › Academy Devices). An academy without one gets the devices whose full or short name matches one of the
 * comma-separated names in academy.device_name, case-insensitive. The biometric database is fed from outside: if it
 * cannot be read, there are simply no devices, never an error page.
 */
final class AcademyDevices
{
    /** @var array<int, object>|null DeviceId => device row */
    private ?array $devices = null;

    /** @var array<string, array<int, true>>|null lower(name) => DeviceIds */
    private ?array $nameMap = null;

    private bool $unreadable = false;

    /** @param  bool|null  $hasCodeColumn  null: look at the database (CI3 reads it the same way, has_code_column()) */
    public function __construct(private ?bool $hasCodeColumn = null)
    {
    }

    /**
     * Whether academy.academy_code exists. CI3 adds it with academy_code_migration.sql; until then devices come only from
     * the device-name match and cannot be set here (review I2).
     */
    public function hasCodeColumn(): bool
    {
        if ($this->hasCodeColumn === null) {
            try {
                $this->hasCodeColumn = Schema::hasColumn('academy', 'academy_code');
            } catch (Throwable) {
                $this->hasCodeColumn = false;
            }
        }

        return $this->hasCodeColumn;
    }

    public static function database(): string
    {
        $name = (string) config('legacy.attendance_database');
        if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new RuntimeException('legacy.attendance_database must be a plain database name.');
        }

        return $name;
    }

    /** @return array<int, object> every device, by full name */
    public function devices(): array
    {
        if ($this->devices === null) {
            $this->devices = [];
            try {
                $rows = DB::table(self::database().'.devices')->orderBy('DeviceFName')->orderBy('DeviceId')
                    ->get(['DeviceId', 'DeviceFName', 'DeviceSName', 'LastLogDownloadDate']);
                foreach ($rows as $row) {
                    $this->devices[(int) $row->DeviceId] = $row;
                }
            } catch (Throwable $e) {
                $this->unreadable = true;
                Log::warning('Academy devices: the biometric database could not be read', ['exception' => $e->getMessage()]);
            }
        }

        return $this->devices;
    }

    public function unreadable(): bool
    {
        $this->devices();

        return $this->unreadable;
    }

    public function label(int $id): string
    {
        $device = $this->devices()[$id] ?? null;

        return $device ? (trim((string) $device->DeviceFName) ?: trim((string) $device->DeviceSName) ?: 'Device '.$id) : 'Unknown device';
    }

    /** "89, 28,,x" => [89, 28]: positive numbers, each once, in order. @return list<int> */
    public function parseIds(?string $value): array
    {
        $ids = [];
        foreach (explode(',', (string) $value) as $part) {
            $id = (int) trim($part);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /** academy_code when set, otherwise the device-name match. @return array{ids: list<int>, source: 'code'|'name'|'none'} */
    public function resolve(?string $code, ?string $deviceName): array
    {
        $ids = $this->parseIds($code);
        if ($ids !== []) {
            return ['ids' => $ids, 'source' => 'code'];
        }
        $ids = $this->idsFromName($deviceName);

        return ['ids' => $ids, 'source' => $ids === [] ? 'none' : 'name'];
    }

    /**
     * Active academies by name, once per academy_id (CI3 listed each duplicate row; they are the same academy).
     *
     * @return list<array{id: int, name: string, type: string, device_name: string, ids: list<int>, source: string}>
     */
    public function academies(): array
    {
        $byId = [];
        $columns = ['academy_id', 'academy', 'academy_type', 'device_name', ...($this->hasCodeColumn() ? ['academy_code'] : [])];
        foreach (DB::table('academy')->where('status', 1)->orderBy('id')->get($columns) as $row) {
            $id = (int) $row->academy_id;
            if (isset($byId[$id])) {
                continue;
            }
            $byId[$id] = ['id' => $id, 'name' => trim((string) $row->academy), 'type' => trim((string) $row->academy_type),
                'device_name' => trim((string) $row->device_name)] + $this->resolve($row->academy_code ?? null, $row->device_name);
        }
        $rows = array_values($byId);
        usort($rows, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);

        return $rows;
    }

    /** @param list<array{source: string}> $rows @return array{code: int, name: int, none: int} */
    public function counts(array $rows): array
    {
        $counts = ['code' => 0, 'name' => 0, 'none' => 0];
        foreach ($rows as $row) {
            $counts[$row['source']]++;
        }

        return $counts;
    }

    /** @param list<array{id: int, name: string, ids: list<int>}> $rows @return array<int, array<int, string>> DeviceId => [academy_id => name] */
    public function usedBy(array $rows): array
    {
        $used = [];
        foreach ($rows as $row) {
            foreach ($row['ids'] as $deviceId) {
                $used[$deviceId][$row['id']] = $row['name'];
            }
        }

        return $used;
    }

    /**
     * Sets the academy's devices on every row of that academy_id (they must stay the same for lookups). An empty list
     * stores NULL, so the device-name match applies again.
     *
     * @param  array<int|string>  $deviceIds
     * @return list<int> the ids saved
     *
     * @throws InvalidArgumentException with a message for the user
     */
    public function save(int $academyId, array $deviceIds): array
    {
        if (! $this->hasCodeColumn()) {
            throw new InvalidArgumentException('The academy.academy_code column does not exist on this database yet, so devices cannot be set here. Run the old system\'s academy_code_migration.sql first.');
        }
        $known = $this->devices();
        $ids = [];
        foreach ($deviceIds as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            if (! isset($known[$id])) {
                throw new InvalidArgumentException("Device ID {$id} does not exist in the biometric database.");
            }
            $ids[$id] = $id;
        }
        $ids = array_values($ids);
        $value = $ids === [] ? null : implode(',', $ids);
        if ($value !== null && strlen($value) > 255) {
            throw new InvalidArgumentException('Too many devices for one academy.');
        }

        DB::table('academy')->where('academy_id', $academyId)->update(['academy_code' => $value]);

        return $ids;
    }

    /** @return list<int> */
    private function idsFromName(?string $deviceName): array
    {
        if ($this->nameMap === null) {
            $this->nameMap = [];
            foreach ($this->devices() as $id => $device) {
                foreach ([$device->DeviceFName, $device->DeviceSName] as $name) {
                    $key = mb_strtolower(trim((string) $name));
                    if ($key !== '') {
                        $this->nameMap[$key][$id] = true;
                    }
                }
            }
        }

        $ids = [];
        foreach (explode(',', (string) $deviceName) as $name) {
            $key = mb_strtolower(trim($name));
            foreach (array_keys($this->nameMap[$key] ?? []) as $id) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }
}
