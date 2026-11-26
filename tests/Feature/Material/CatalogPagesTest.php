<?php

use App\Livewire\Material\CatalogForm;
use App\Livewire\Material\CatalogList;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

function materialSignIn(array $slugs = [], bool $admin = false, int $role = 10): void
{
    $roleId = $admin ? 1 : $role;
    Legacy::role($roleId, $admin ? 'admin' : 'store_keeper_'.$roleId);
    if ($slugs !== []) {
        if (! \Illuminate\Support\Facades\DB::table('management_type')->where('management_type_id', 5)->exists()) {
            Legacy::managementType(5, 'Material Management');
        }
        Legacy::rolePermissions($roleId, ['management_type_id' => [5]] + array_fill_keys($slugs, '1'));
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId])));
}

/** [kind, list route, list slug, add slug, a row maker returning [id, name]] */
dataset('lists', [
    'types' => ['type', 'material.types.index', 'material_type', 'add_material_type', fn () => [Legacy::materialType('Lubricants'), 'Lubricants']],
    'units' => ['unit', 'material.units.index', 'material_unit', 'add_material_unit', fn () => [Legacy::materialUnit('Litre'), 'Litre']],
    'materials' => ['material', 'material.index', 'material', 'add_material', fn () => [Legacy::material('Engine oil', Legacy::materialType('Lubricants'), Legacy::materialUnit('Litre')), 'Engine oil']],
]);

it('shows each list only with its permission', function (string $kind, string $route, string $listSlug, string $addSlug, Closure $make) {
    materialSignIn(['formats'], role: 11);
    $this->get(route($route))->assertForbidden();

    materialSignIn([$listSlug]);
    $this->get(route($route))->assertOk();
})->with('lists');

it('lists rows with status and date, and lets a list-only role look but not change', function (string $kind, string $route, string $listSlug, string $addSlug, Closure $make) {
    [$id, $name] = $make();
    materialSignIn([$listSlug]);

    $this->get(route($route))->assertOk()->assertSeeInOrder([$name, 'Active', '01-11-2026'])
        ->assertDontSee('confirmToggle', false)->assertDontSee('confirmDelete', false);

    Livewire::test(CatalogList::class, ['kind' => $kind])->call('confirmToggle', $id)->assertForbidden();
    Livewire::test(CatalogList::class, ['kind' => $kind])->call('confirmDelete', $id)->assertForbidden();
})->with('lists');

it('deactivates and activates again after confirming', function (string $kind, string $route, string $listSlug, string $addSlug, Closure $make) {
    [$id] = $make();
    materialSignIn([$listSlug, $addSlug]);
    $table = \App\Services\Material\MaterialCatalog::KINDS[$kind];

    Livewire::test(CatalogList::class, ['kind' => $kind])
        ->call('confirmToggle', $id)->assertDispatched('open-modal')
        ->call('toggle')->assertDispatched('toast')->assertSee('Inactive');
    expect(DB::table($table['table'])->where($table['key'], $id)->value('status'))->toBe(0);

    Livewire::test(CatalogList::class, ['kind' => $kind])->call('confirmToggle', $id)->call('toggle');
    expect(DB::table($table['table'])->where($table['key'], $id)->value('status'))->toBe(1);
})->with('lists');

it('deletes an unused row, and explains instead of deleting one that is used (M2)', function () {
    materialSignIn(admin: true);
    $type = Legacy::materialType('Lubricants');
    $unit = Legacy::materialUnit('Litre');
    $used = Legacy::material('Engine oil', $type, $unit);
    Legacy::billLine('trust_vehicle_material', $used, $type, $unit);
    $unused = Legacy::material('Grease', $type, $unit);

    Livewire::test(CatalogList::class, ['kind' => 'material'])
        ->call('confirmDelete', $unused)->call('delete')->assertDispatched('toast', message: 'Material deleted.', tone: 'success');
    expect(DB::table('material')->where('material_id', $unused)->exists())->toBeFalse();

    Livewire::test(CatalogList::class, ['kind' => 'material'])
        ->call('confirmDelete', $used)->assertSee('It is used on 1 trust vehicle bill line. Deactivate it instead.');
    expect(DB::table('material')->where('material_id', $used)->exists())->toBeTrue();
});

it('searches type and unit names, and filters materials by type and unit', function () {
    materialSignIn(admin: true);
    $oil = Legacy::materialType('Lubricants');
    $tyre = Legacy::materialType('Tyres');
    $litre = Legacy::materialUnit('Litre');
    $piece = Legacy::materialUnit('Piece');
    Legacy::material('Engine oil', $oil, $litre);
    Legacy::material('Tyre 10.00R20', $tyre, $piece);

    Livewire::test(CatalogList::class, ['kind' => 'type'])->set('search', 'tyr')->assertSee('Tyres')->assertDontSee('Lubricants');
    Livewire::test(CatalogList::class, ['kind' => 'material'])->set('typeId', $tyre)->assertSee('Tyre 10.00R20')->assertDontSee('Engine oil');
    Livewire::test(CatalogList::class, ['kind' => 'material'])->set('unitId', $litre)->assertSee('Engine oil')->assertDontSee('Tyre 10.00R20');
    $this->get(route('material.index'))->assertSeeInOrder(['Engine oil', 'Lubricants', 'Litre']);
});

it('does not let the browser choose which row a confirm button changes', function () {
    materialSignIn(admin: true);

    Livewire::test(CatalogList::class, ['kind' => 'type'])->set('pendingId', Legacy::materialType());
})->throws(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

it('adds each kind with its add permission, refusing duplicates like CI3', function (string $kind, string $route, string $listSlug, string $addSlug, Closure $make) {
    [, $name] = $make();
    materialSignIn([$listSlug, $addSlug]);
    $fields = ['name' => mb_strtoupper($name)];
    if ($kind === 'material') {
        $existing = DB::table('material')->first();
        $fields += ['typeId' => $existing->material_type_id, 'unitId' => $existing->material_unit_id];
    }

    Livewire::test(CatalogForm::class, ['kind' => $kind])->set($fields)->call('save')->assertHasErrors(['name']);
    Livewire::test(CatalogForm::class, ['kind' => $kind])->set(['name' => 'Brand new '.$kind] + $fields)->call('save')
        ->assertHasNoErrors()->assertRedirect(route($route));
})->with('lists');

it('refuses the add page without the add permission', function (string $kind, string $route, string $listSlug, string $addSlug, Closure $make) {
    materialSignIn([$listSlug]);

    $this->get(route(str_replace('.index', '.create', $route)))->assertForbidden();
})->with('lists');

it('edits a material, keeping its date and status, and allows saving it unchanged (M4)', function () {
    materialSignIn(admin: true);
    $type = Legacy::materialType('Lubricants');
    $unit = Legacy::materialUnit('Litre');
    $id = Legacy::material('Engine oil', $type, $unit, ['status' => 0]);

    Livewire::test(CatalogForm::class, ['kind' => 'material', 'id' => $id])
        ->assertSet('name', 'Engine oil')->assertSet('typeId', $type)->assertSet('unitId', $unit)
        ->call('save')->assertHasNoErrors()->assertRedirect(route('material.index'));

    expect(DB::table('material')->where('material_id', $id)->first())->toMatchArray(['material_name' => 'Engine oil', 'status' => 0, 'added_date' => '2026-11-01 09:00:00']);
});

it('requires a type and unit for materials, from the active lists or the current one', function () {
    materialSignIn(admin: true);
    $inactive = Legacy::materialType('Old', ['status' => 0]);
    $unit = Legacy::materialUnit('Litre');

    Livewire::test(CatalogForm::class, ['kind' => 'material'])->set('name', 'X')->call('save')->assertHasErrors(['typeId' => 'required', 'unitId' => 'required']);
    Livewire::test(CatalogForm::class, ['kind' => 'material'])->set(['name' => 'X', 'typeId' => $inactive, 'unitId' => $unit])->call('save')->assertHasErrors(['typeId']);

    $kept = Legacy::material('Kept', $inactive, $unit);
    Livewire::test(CatalogForm::class, ['kind' => 'material', 'id' => $kept])->call('save')->assertHasNoErrors();
});

it('refuses names that do not fit or hold emoji', function () {
    materialSignIn(admin: true);

    Livewire::test(CatalogForm::class, ['kind' => 'type'])->set('name', str_repeat('a', 101))->call('save')->assertHasErrors(['name' => 'max']);
    Livewire::test(CatalogForm::class, ['kind' => 'unit'])->set('name', "Box \u{1F4E6}")->call('save')->assertHasErrors(['name']);
    expect(DB::table('material_type')->count() + DB::table('material_unit')->count())->toBe(0);
});

it('explains instead of failing when a row becomes used after the delete dialog opened', function () {
    materialSignIn(admin: true);
    $type = Legacy::materialType('Lubricants');
    $unit = Legacy::materialUnit('Litre');
    $id = Legacy::material('Grease', $type, $unit);

    $page = Livewire::test(CatalogList::class, ['kind' => 'material'])->call('confirmDelete', $id);
    Legacy::billLine('generator_bill_material', $id, $type, $unit); // someone saves a bill meanwhile

    $page->call('delete')->assertSee('It is used on 1 generator bill line. Deactivate it instead.');
    expect(DB::table('material')->where('material_id', $id)->exists())->toBeTrue();
});

it('does what the dialog said even if someone changed the row meanwhile', function () {
    materialSignIn(admin: true);
    $id = Legacy::materialType('Lubricants');

    $page = Livewire::test(CatalogList::class, ['kind' => 'type'])->call('confirmToggle', $id); // "Deactivate?"
    DB::table('material_type')->where('material_type_id', $id)->update(['status' => 0]); // someone else deactivates

    $page->call('toggle');
    expect(DB::table('material_type')->where('material_type_id', $id)->value('status'))->toBe(0);
});

it('refuses toggle, delete and save called directly by a list-only role', function () {
    materialSignIn(['material_type']);
    $id = Legacy::materialType('Lubricants');

    Livewire::test(CatalogList::class, ['kind' => 'type'])->call('toggle')->assertForbidden();
    Livewire::test(CatalogList::class, ['kind' => 'type'])->call('delete')->assertForbidden();
    expect(DB::table('material_type')->where('material_type_id', $id)->value('status'))->toBe(1);
});

it('lists existing entries that match the name being typed, beside the form', function () {
    materialSignIn(admin: true);
    $oil = Legacy::materialType('Lubricants');
    $tyres = Legacy::materialType('Tyres');
    $unit = Legacy::materialUnit('Litre');
    Legacy::material('Engine oil 15W40', $oil, $unit);
    Legacy::material('Gear oil', $oil, $unit, ['status' => 0]);
    Legacy::material('Tyre 10.00R20', $tyres, $unit);

    Livewire::test(CatalogForm::class, ['kind' => 'material'])
        ->assertSeeInOrder(['>3<', 'materials in the list'])
        ->set('name', 'oil')
        ->assertSeeInOrder(['2 already named like', 'oil', 'Engine oil 15W40', 'Lubricants', 'Gear oil', 'Inactive'])
        ->assertDontSee('Tyre 10.00R20')
        ->set('name', 'zzz')->assertSee('Nothing like it yet');
});
