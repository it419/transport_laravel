<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Material Management in a real browser: menus, confirm dialogs and the material form's selects. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->type = Legacy::materialType('Lubricants');
    $this->unit = Legacy::materialUnit('Litre');
});

it('deactivates a type from the row menu after confirming', function () {
    visit('/material/types')
        ->assertSee('Lubricants')->assertSee('Active')
        ->click('button[aria-label="Actions"]')
        ->click('[wire\:click="confirmToggle('.$this->type.')"]')
        ->waitForText('Deactivate material type?')
        ->click('[wire\:click="toggle"]')
        ->waitForText('Material type deactivated.')
        ->assertSee('Inactive')
        ->assertNoJavaScriptErrors();

    expect(DB::table('material_type')->where('material_type_id', $this->type)->value('status'))->toBe(0);
});

it('explains why a material used on a bill cannot be deleted, and keeps it', function () {
    $id = Legacy::material('Engine oil', $this->type, $this->unit);
    Legacy::billLine('trust_vehicle_material', $id, $this->type, $this->unit);

    visit('/material')
        ->click('button[aria-label="Actions"]')
        ->click('[wire\:click="confirmDelete('.$id.')"]')
        ->waitForText('It is used on 1 trust vehicle bill line. Deactivate it instead.')
        ->assertNotPresent('[wire\:click="delete"]')
        ->assertNoJavaScriptErrors();

    expect(DB::table('material')->where('material_id', $id)->exists())->toBeTrue();
});

it('adds a material with its type and unit, then finds it with the type filter', function () {
    $tyres = Legacy::materialType('Tyres');
    Legacy::material('Tyre 10.00R20', $tyres, $this->unit);

    visit('/material/create')
        ->select('#typeId', (string) $this->type)
        ->select('#unitId', (string) $this->unit)
        ->type('#name', 'Engine oil 15W40')
        ->press('Save material')
        ->waitForText('Material saved successfully')
        ->assertPathIs('/material')
        ->select('select[aria-label="Material type"]', (string) $this->type)
        ->waitForText('1–1 of 1')
        ->assertSee('Engine oil 15W40')->assertDontSee('Tyre 10.00R20')
        ->assertNoJavaScriptErrors();

    expect(DB::table('material')->where('material_name', 'Engine oil 15W40')->first())
        ->toMatchArray(['material_type_id' => $this->type, 'material_unit_id' => $this->unit, 'status' => 1]);
});

it('refuses a duplicate type with a message on the field', function () {
    visit('/material/types/create')
        ->type('#name', 'LUBRICANTS')
        ->press('Save material type')
        ->waitForText('This material type already exists.')
        ->assertNoJavaScriptErrors();

    expect(DB::table('material_type')->count())->toBe(1);
});

it('works on a phone and in dark mode', function () {
    Legacy::material('Engine oil', $this->type, $this->unit);

    visit('/material')->on()->mobile()->inDarkMode()
        ->assertSee('Engine oil')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});
