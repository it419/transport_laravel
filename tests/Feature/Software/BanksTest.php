<?php

use App\Livewire\Software\BankForm;
use App\Livewire\Software\BankList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Software Management › Banks (CI3 Software::banks / banks_listing / add_bank / save_bank / update_bank). */
function bankRow(string $name, string $alias, string $created = '2026-01-01 10:00:00'): int
{
    return (int) DB::table('banks')->insertGetId(['bank_name' => $name, 'bank_alias_name' => $alias, 'created_date' => $created]);
}

it('opens the banks list only with banks, the add form with add_bank and the edit form with update_bank', function () {
    $id = bankRow('Canara Bank', 'canara');
    softwareSignIn(['roles']);
    $this->get(route('software.banks.index'))->assertForbidden();
    $this->get(route('software.banks.create'))->assertForbidden();
    $this->get(route('software.banks.edit', $id))->assertForbidden();

    softwareSignIn(['banks', 'add_bank', 'update_bank'], role: 13);
    $this->get(route('software.banks.index'))->assertOk()->assertSee(route('software.banks.create'), false)->assertSee(route('software.banks.edit', $id), false);
    $this->get(route('software.banks.create'))->assertOk();
    $this->get(route('software.banks.edit', $id))->assertOk();
});

it('lists every bank by name A to Z and searches by name', function () {
    bankRow('State Bank of India', 'sbi');
    bankRow('Axis Bank', 'axis');
    bankRow('HDFC Bank', 'hdfc');
    softwareSignIn(['banks']);

    Livewire::test(BankList::class)
        ->assertSeeInOrder(['Axis Bank', 'HDFC Bank', 'State Bank of India'])
        ->assertDontSee(route('software.banks.create'), false)
        ->set('search', 'hdfc')
        ->assertSee('HDFC Bank')->assertDontSee('Axis Bank');
});

it('adds a bank with its alias and the time it was added', function () {
    $this->travelTo('2026-11-18 09:30:00');
    softwareSignIn(['banks', 'add_bank']);

    Livewire::test(BankForm::class)
        ->set('name', 'Punjab & Sind Bank')->set('alias', 'psb')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('software.banks.index'));

    $row = DB::table('banks')->where('bank_name', 'Punjab & Sind Bank')->first();
    expect($row->bank_alias_name)->toBe('psb')->and($row->created_date)->toBe('2026-11-18 09:30:00');
});

it('refuses a bank name that already exists, and empty fields', function (string $name, string $alias, string $field) {
    bankRow('Canara Bank', 'canara');
    softwareSignIn(['banks', 'add_bank']);

    Livewire::test(BankForm::class)->set('name', $name)->set('alias', $alias)->call('save')->assertHasErrors([$field]);

    expect(DB::table('banks')->count())->toBe(1);
})->with([
    'same name, other case' => [' canara bank ', 'canara2', 'name'],
    'no name' => ['', 'x', 'name'],
    'no alias' => ['Other Bank', '', 'alias'],
]);

it('edits a bank but keeps the date it was added, and lets it keep its own name', function () {
    $id = bankRow('Canra Bank', 'canara', '2022-11-28 13:02:48');
    softwareSignIn(['banks', 'update_bank']);

    Livewire::test(BankForm::class, ['id' => $id])
        ->assertSet('name', 'Canra Bank')->assertSet('alias', 'canara')
        ->set('name', 'Canara Bank')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('software.banks.index'));

    $row = DB::table('banks')->where('id', $id)->first();
    expect($row->bank_name)->toBe('Canara Bank')->and($row->bank_alias_name)->toBe('canara')->and($row->created_date)->toBe('2022-11-28 13:02:48');

    Livewire::test(BankForm::class, ['id' => $id])->call('save')->assertHasNoErrors();
});

it('answers 404 for a bank that does not exist', function () {
    softwareSignIn(['banks', 'update_bank']);

    $this->get(route('software.banks.edit', 9999))->assertNotFound();
});
