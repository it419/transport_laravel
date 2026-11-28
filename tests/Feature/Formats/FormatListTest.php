<?php

use App\Livewire\Formats\FormatList;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

function formatsSignIn(string $role, array $slugs = []): int
{
    $roleId = $role === 'admin' ? 1 : 17;
    Legacy::role($roleId, $role);
    if ($slugs !== []) {
        Legacy::managementType(28, 'Formats and Documents');
        Legacy::rolePermissions($roleId, ['management_type_id' => [28]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('refuses the list without the "formats" permission', function () {
    formatsSignIn('accountant');
    $this->get(route('formats.index'))->assertForbidden();
});

it('lists active formats newest first with name, file and date', function () {
    formatsSignIn('admin');
    Legacy::formatDocument(['format_name' => 'Leave form', 'format_doc_document' => '1700000001.pdf', 'added_date' => '2026-11-05']);
    Legacy::formatDocument(['format_name' => 'Duty slip', 'format_doc_document' => '1700000002.png', 'added_date' => '2026-10-01']);
    Legacy::formatDocument(['format_name' => 'Gone form', 'status' => '0']);

    $this->get(route('formats.index'))->assertOk()
        ->assertSeeInOrder(['Leave form', 'PDF', '05-11-2026', 'Duty slip', 'PNG', '01-10-2026'])
        ->assertDontSee('Gone form');
});

it('searches names literally', function () {
    formatsSignIn('admin');
    Legacy::formatDocument(['format_name' => "Driver's slip"]);
    Legacy::formatDocument(['format_name' => 'Leave form']);

    Livewire::test(FormatList::class)->set('search', "Driver's")->assertSee("Driver's slip")->assertDontSee('Leave form');
});

it('shows View, Edit and Deactivate only with their permissions, and refuses direct calls', function () {
    formatsSignIn('accountant', ['formats']);
    $id = Legacy::formatDocument(['format_name' => 'Leave form']);

    $this->get(route('formats.index'))->assertOk()->assertSee('Leave form')
        ->assertDontSee(route('formats.show', $id), false)
        ->assertDontSee(route('formats.edit', $id), false)
        ->assertDontSee('confirmDeactivate', false)
        ->assertDontSee(route('formats.create'), false);

    Livewire::test(FormatList::class)->call('confirmDeactivate', $id)->assertForbidden();
});

it('deactivates after confirming, for a role with deactivate_formats', function () {
    formatsSignIn('accountant', ['formats', 'deactivate_formats']);
    $id = Legacy::formatDocument(['format_name' => 'Leave form']);

    Livewire::test(FormatList::class)
        ->call('confirmDeactivate', $id)->assertDispatched('open-modal', 'deactivate-format')
        ->call('deactivate')->assertDispatched('toast')
        ->assertDontSee('Leave form');

    expect(DB::table('format_document')->where('format_id', $id)->value('status'))->toBe('0');
});

it('does not let the browser choose which row the confirm button deactivates', function () {
    formatsSignIn('admin');
    $id = Legacy::formatDocument();

    Livewire::test(FormatList::class)->set('deactivatingId', $id);
})->throws(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

it('explains instead of failing when the format was already removed by someone else', function () {
    formatsSignIn('admin');
    $id = Legacy::formatDocument(['status' => '0']);

    Livewire::test(FormatList::class)->call('confirmDeactivate', $id)
        ->assertDispatched('toast')->assertNotDispatched('open-modal');
});

it('renders the confirm dialog with valid JavaScript (no uncompiled Blade directives)', function () {
    formatsSignIn('admin');
    Legacy::formatDocument();

    // The modal knows its name; the confirm buttons inside it close it through its own state (CSP-safe Alpine, S8)
    $this->get(route('formats.index'))->assertOk()
        ->assertDontSee('@js(', false)
        ->assertSee("x-data=\"modal('deactivate-format')\"", false)
        ->assertSee('x-on:click="open = false"', false);
});
