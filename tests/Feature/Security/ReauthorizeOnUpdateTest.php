<?php

use App\Livewire\Documents\IssuedPage;
use App\Livewire\Parking\StatusPage;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/**
 * Security review S14: a component that checks access only when the page opens keeps answering an open tab after the
 * permission is taken away. Every component that checks in mount() must check again on later requests: in render(),
 * hydrate()/boot(), or through App\Livewire\Concerns\ReauthorizesOnUpdate.
 */

/** @return array<string, string> method name => body, for the methods of a class file */
function livewireMethods(string $code): array
{
    preg_match_all('/function (\w+)\(.*?\n    \}/s', $code, $m, PREG_SET_ORDER);

    return collect($m)->mapWithKeys(fn ($x) => [$x[1] => $x[0]])->all();
}

it('makes every component that checks access on open check it again on every request', function () {
    $checks = fn (?string $body) => $body !== null && preg_match('/Gate::|authorize|abort_unless|abort_if|AdminOnly|allows\(/', $body) === 1;
    $offenders = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Livewire'))) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $code = file_get_contents($file->getPathname());
        $methods = livewireMethods($code);
        if (! $checks($methods['mount'] ?? null)) {
            continue;
        }
        $usesTrait = str_contains($code, 'use ReauthorizesOnUpdate;');
        $later = $checks($methods['render'] ?? null) || $checks($methods['hydrate'] ?? null) || $checks($methods['boot'] ?? null);
        // render() calling a helper of this class that checks (e.g. $this->vendor()) counts as checking
        if (! $later && preg_match_all('/\$this->(\w+)\(/', $methods['render'] ?? '', $calls)) {
            $later = collect($calls[1])->contains(fn ($helper) => $checks($methods[$helper] ?? null));
        }
        if ($usesTrait && ! str_contains($methods['mount'], '$this->authorizeAccess(')) {
            $offenders[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()).' (uses the trait but mount() does not call authorizeAccess())';
        } elseif (! $usesTrait && ! $later) {
            $offenders[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    sort($offenders);
    expect($offenders)->toBe([]);
});

it('stops an open Issued documents tab at its next request once the permission is taken away', function () {
    $baru = Legacy::academyNamed('Baru Sahib');
    Legacy::role(31, 'docs_role');
    Legacy::rolePermissions(31, ['management_type_id' => [\App\Livewire\Documents\DocumentPage::GROUP], 'document_log' => '1']);
    $id = Legacy::staff(['role_id' => 31]);
    Legacy::staffIn($id, $baru);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
    $tab = Livewire::test(IssuedPage::class)->assertOk();

    DB::table('staff_permission')->where('role_id', 31)->delete(); // an admin takes the page away from the role
    app()->forgetScopedInstances(); // the tab's next request: permissions are read again (MenuPermission is per request)

    $tab->call('$refresh')->assertForbidden();
});

it('stops an open parking status tab at its next request once the permission is taken away', function () {
    Legacy::role(32, 'parking_role');
    Legacy::rolePermissions(32, ['management_type_id' => [\App\Livewire\Parking\LocationList::GROUP], 'status_list' => '1']);
    $id = Legacy::staff(['role_id' => 32]);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
    $tab = Livewire::test(StatusPage::class)->assertOk();

    DB::table('staff_permission')->where('role_id', 32)->delete();
    app()->forgetScopedInstances();

    $tab->call('$refresh')->assertForbidden();
});
