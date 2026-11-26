<?php

use App\Queries\Material\MaterialQuery;
use App\Services\Material\InUseException;
use App\Services\Material\MaterialCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-12 11:15:00');
    $this->catalog = app(MaterialCatalog::class);
    $this->query = app(MaterialQuery::class);
});
afterEach(fn () => Carbon::setTestNow());

it('creates types, units and materials the way CI3 does (M1, M6)', function () {
    $type = $this->catalog->createType('  Lubricants ', staffId: 221);
    $unit = $this->catalog->createUnit('Litre', staffId: 221);
    $material = $this->catalog->createMaterial('Engine oil 15W40', $type, $unit, staffId: 221);

    expect(DB::table('material_type')->where('material_type_id', $type)->first())->toMatchArray(['material_type' => 'Lubricants', 'created_by' => 221, 'added_date' => '2026-11-12 11:15:00', 'status' => 1])
        ->and(DB::table('material_unit')->where('material_unit_id', $unit)->first())->toMatchArray(['material_unit' => 'Litre', 'material_type_id' => 0, 'status' => 1])
        ->and(DB::table('material')->where('material_id', $material)->first())->toMatchArray(['material_name' => 'Engine oil 15W40', 'material_type_id' => $type, 'material_unit_id' => $unit, 'created_by' => 221, 'status' => 1]);
});

it('edits names without touching creator, date or status (M4)', function () {
    $type = Legacy::materialType('Old', ['created_by' => 7, 'status' => 0]);
    $unit = Legacy::materialUnit('Ltr', ['created_by' => 7]);
    $material = Legacy::material('Oil', $type, $unit, ['created_by' => 7, 'status' => 0]);
    $other = Legacy::materialType('Other');

    $this->catalog->updateType($type, 'New');
    $this->catalog->updateUnit($unit, 'Litre');
    $this->catalog->updateMaterial($material, 'Engine oil', $other, $unit);

    expect(DB::table('material_type')->where('material_type_id', $type)->first())->toMatchArray(['material_type' => 'New', 'created_by' => 7, 'added_date' => '2026-11-01 09:00:00', 'status' => 0])
        ->and(DB::table('material_unit')->where('material_unit_id', $unit)->value('material_unit'))->toBe('Litre')
        ->and(DB::table('material')->where('material_id', $material)->first())->toMatchArray(['material_name' => 'Engine oil', 'material_type_id' => $other, 'status' => 0, 'created_by' => 7]);
});

it('finds duplicates like CI3 (same name, any case) but not the row being edited (M4, M5)', function () {
    $type = Legacy::materialType('Lubricants');
    $unit = Legacy::materialUnit('Litre');
    $oil = Legacy::material('Engine oil', $type, $unit);

    expect($this->catalog->typeTaken(' lubricants '))->toBeTrue()
        ->and($this->catalog->typeTaken('Lubricants', exceptId: $type))->toBeFalse()
        ->and($this->catalog->unitTaken('LITRE'))->toBeTrue()
        ->and($this->catalog->materialTaken('engine oil', $type, $unit))->toBeTrue()
        ->and($this->catalog->materialTaken('Engine oil', $type, $unit, exceptId: $oil))->toBeFalse()
        ->and($this->catalog->materialTaken('Engine oil', $type, Legacy::materialUnit('Can')))->toBeFalse();
});

it('switches one row active or inactive (M3)', function () {
    $a = Legacy::materialType('A');
    $b = Legacy::materialType('B');

    $this->catalog->setActive('type', $a, false);

    expect(DB::table('material_type')->where('material_type_id', $a)->value('status'))->toBe(0)
        ->and(DB::table('material_type')->where('material_type_id', $b)->value('status'))->toBe(1);

    $this->catalog->setActive('type', $a, true);
    expect(DB::table('material_type')->where('material_type_id', $a)->value('status'))->toBe(1);
});

it('deletes only what nothing uses, and says what uses the rest (M2)', function () {
    $type = Legacy::materialType('Lubricants');
    $unit = Legacy::materialUnit('Litre');
    $usedOnBill = Legacy::material('Engine oil', $type, $unit);
    Legacy::billLine('trust_vehicle_material', $usedOnBill, $type, $unit);
    Legacy::billLine('generator_bill_material', $usedOnBill, $type, $unit);
    $unused = Legacy::material('Grease', $type, $unit);
    $spareType = Legacy::materialType('Spare');

    expect($this->catalog->usage('material', $usedOnBill))->toBe(['trust vehicle bill line' => 1, 'generator bill line' => 1])
        ->and($this->catalog->usage('type', $type))->toBe(['material' => 2, 'trust vehicle bill line' => 1, 'generator bill line' => 1])
        ->and($this->catalog->usage('type', $spareType))->toBe([]);

    $this->catalog->delete('material', $unused);
    $this->catalog->delete('type', $spareType);
    expect(DB::table('material')->where('material_id', $unused)->exists())->toBeFalse()
        ->and(DB::table('material_type')->where('material_type_id', $spareType)->exists())->toBeFalse();

    expect(fn () => $this->catalog->delete('material', $usedOnBill))->toThrow(InUseException::class, 'used on 1 trust vehicle bill line and 1 generator bill line');
    expect(DB::table('material')->where('material_id', $usedOnBill)->exists())->toBeTrue();
});

it('lists every row newest first, with search, and materials with their type and unit names (M7)', function () {
    $type = Legacy::materialType('Lubricants', ['added_date' => '2026-10-01 00:00:00']);
    $old = Legacy::materialType('Old type', ['added_date' => '2026-01-01 00:00:00', 'status' => 0]);
    $unit = Legacy::materialUnit('Litre');
    Legacy::material('Engine oil', $type, $unit, ['added_date' => '2026-11-02 00:00:00']);
    Legacy::material('Lost unit', $type, 999, ['added_date' => '2026-11-01 00:00:00']);
    Legacy::material('Other', Legacy::materialType('Tyres'), $unit, ['added_date' => '2026-10-01 00:00:00']);

    expect($this->query->types()->pluck('material_type')->all())->toBe(['Tyres', 'Lubricants', 'Old type'])
        ->and($this->query->types('Old')->pluck('material_type_id')->map(fn ($id) => (int) $id)->all())->toBe([$old])
        ->and($this->query->types('%')->count())->toBe(0);

    $rows = $this->query->materials(typeId: $type)->get();
    expect($rows->pluck('material_name')->all())->toBe(['Engine oil', 'Lost unit'])
        ->and($rows[0]->type_name)->toBe('Lubricants')->and($rows[0]->unit_name)->toBe('Litre')
        ->and($rows[1]->unit_name)->toBeNull()
        ->and($this->query->materials(unitId: $unit, search: 'oil')->pluck('material_name')->all())->toBe(['Engine oil']);
});

it('offers only active types and units in the material form, by name like CI3', function () {
    Legacy::materialType('Tyres');
    Legacy::materialType('Batteries');
    Legacy::materialType('Old', ['status' => 0]);

    expect(array_values($this->query->activeTypeOptions()))->toBe(['Batteries', 'Tyres']);
});

it('deletes in one statement that re-checks every reference', function () {
    $type = Legacy::materialType('Spare');
    $queries = [];
    DB::listen(function ($q) use (&$queries) { $queries[] = $q->sql; });

    $this->catalog->delete('type', $type);

    $delete = collect($queries)->first(fn ($sql) => str_starts_with($sql, 'delete'));
    expect($delete)->toContain('not exists')->toContain('`trust_vehicle_material`')->toContain('`generator_bill_material`')->toContain('`material`');
});
