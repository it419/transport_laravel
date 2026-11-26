<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\Legacy;

/**
 * Standing security checks for every ported module (docs/migration/security.md). New modules are covered
 * automatically: every named GET route is checked unless it is listed below with the reason it is different.
 */

/** Open without signing in, by design (reviewed). */
const OPEN_ROUTES = ['login', 'login.password', 'sso.consume', 'sso.logout'];

/**
 * Need a signed-in staff member but no menu permission: the shell itself (reviewed). managements.show lists only what
 * LegacyMenu gives the user and answers 404 for any other management (tests/Feature/Shell/ManagementPageTest.php).
 */
const SHELL_ROUTES = ['home', 'dashboard', 'managements.show', 'sso.to-legacy', 'ui-kit'];

/** Registered by vendor packages: Filament's downloads are checked below; Livewire's are its own update/upload endpoints. */
const VENDOR_ROUTE_PREFIXES = ['filament.', 'livewire.', 'storage.', 'ignition.'];

/** Unnamed GET routes that are fine without a name (reviewed): Livewire's script/style assets and the health check. */
const UNNAMED_ALLOWED = ['#^livewire-[0-9a-f]+/#', '#^up$#'];

/** @return list<array{0: string, 1: string}> [route name, URL with every parameter set to 1] */
function checkedRoutes(): array
{
    $routes = [];
    foreach (Route::getRoutes() as $route) {
        $name = $route->getName();
        if ($name === null || ! in_array('GET', $route->methods(), true) || in_array($name, OPEN_ROUTES, true)
            || Str::startsWith($name, VENDOR_ROUTE_PREFIXES)) {
            continue;
        }
        // 1 for each parameter, or the first value a constraint allows (whereIn('file', ['document', …])), so the URL
        // reaches the route and its own checks instead of a plain 404.
        $parameters = [];
        foreach ($route->parameterNames() as $parameter) {
            $pattern = $route->wheres[$parameter] ?? null;
            $parameters[$parameter] = $pattern === null || preg_match('/^(?:'.$pattern.')$/', '1') === 1 ? 1 : explode('|', $pattern)[0];
        }
        $routes[] = [$name, route($name, $parameters)];
    }

    return $routes;
}

it('sends guests to sign-in from every page that is not open by design', function () {
    $checked = 0;
    foreach (checkedRoutes() as [$name, $url]) {
        if ($name === 'ui-kit' && ! app()->environment('local')) {
            continue;
        }
        $this->get($url)->assertRedirect(route('login'));
        $checked++;
    }

    expect($checked)->toBeGreaterThan(20); // every module page, not an empty loop
});

it('refuses every module page to signed-in staff without the menu permission', function () {
    Legacy::role(30, 'no_permissions');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 30])));

    $refused = [];
    foreach (checkedRoutes() as [$name, $url]) {
        if (in_array($name, SHELL_ROUTES, true)) {
            continue;
        }
        $status = $this->get($url)->getStatusCode();
        expect($status)->toBe(403, "{$name} answered {$status} to a role without permissions");
        $refused[] = $name;
    }

    expect($refused)->toContain('interview.index', 'formats.document', 'material.units.edit');
});

it('fails on an unnamed page route, so no route escapes the two checks above', function () {
    $unnamed = [];
    foreach (Route::getRoutes() as $route) {
        if ($route->getName() === null && in_array('GET', $route->methods(), true)
            && collect(UNNAMED_ALLOWED)->every(fn ($pattern) => preg_match($pattern, $route->uri()) !== 1)) {
            $unnamed[] = $route->uri();
        }
    }

    expect($unnamed)->toBe([]);
});

it('keeps vendor download routes closed to guests', function () {
    foreach (Route::getRoutes() as $route) {
        if (Str::startsWith((string) $route->getName(), 'filament.') && in_array('GET', $route->methods(), true)) {
            $status = $this->get(route($route->getName(), array_fill_keys($route->parameterNames(), 1)))->getStatusCode();
            expect($status)->not->toBe(200, $route->getName().' is open to guests');
        }
    }
});

/**
 * Raw-SQL calls whose SQL argument contains a variable (anywhere, over several lines): DB::select/selectOne/scalar/
 * statement/unprepared/update/insert/delete/affectingStatement/raw and ->whereRaw/orWhereRaw/selectRaw/orderByRaw/
 * havingRaw/orHavingRaw/groupByRaw/fromRaw/joinRaw. A call is accepted only with a "safe-sql:" comment in the three
 * lines above it, saying why (for example: column names from a fixed list, values bound).
 *
 * @return list<string> file:line
 */
function sqlBuiltFromVariables(string $code, string $label): array
{
    $tokens = token_get_all($code);
    $static = ['select', 'selectone', 'scalar', 'statement', 'unprepared', 'update', 'insert', 'delete', 'affectingstatement', 'raw'];
    $method = ['whereraw', 'orwhereraw', 'selectraw', 'orderbyraw', 'havingraw', 'orhavingraw', 'groupbyraw', 'fromraw', 'joinraw'];
    $lines = explode("\n", $code);
    $found = [];

    foreach ($tokens as $i => $token) {
        if (! is_array($token) || $token[0] !== T_STRING) {
            continue;
        }
        $name = strtolower($token[1]);
        $prev = fn (int $back) => $tokens[$i - $back] ?? null;
        $isStatic = in_array($name, $static, true) && is_array($prev(1)) && $prev(1)[0] === T_DOUBLE_COLON
            && is_array($prev(2)) && in_array(strtolower($prev(2)[1]), ['db', '\\illuminate\\support\\facades\\db'], true);
        $isMethod = in_array($name, $method, true) && is_array($prev(1)) && in_array($prev(1)[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true);
        if (! $isStatic && ! $isMethod) {
            continue;
        }

        // The first argument: tokens up to a comma at depth 1, or the closing parenthesis.
        $depth = 0;
        $variable = false;
        for ($k = $i + 1; $k < count($tokens); $k++) {
            $t = $tokens[$k];
            if ($t === '(' || $t === '[') {
                $depth++;
            } elseif ($t === ')' || $t === ']') {
                if (--$depth === 0) {
                    break;
                }
            } elseif ($t === ',' && $depth === 1) {
                break;
            } elseif (is_array($t) && in_array($t[0], [T_VARIABLE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true) && $depth >= 1) {
                $variable = true;
            }
        }
        if (! $variable) {
            continue;
        }

        $line = $token[2];
        $context = implode("\n", array_slice($lines, max(0, $line - 4), 3));
        if (! str_contains($context, 'safe-sql:')) {
            $found[] = $label.':'.$line;
        }
    }

    return $found;
}

it('builds no SQL from variables anywhere in app/ (bindings only, or a reviewed safe-sql note)', function () {
    $offenders = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $label = str_replace('\\', '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()));
            array_push($offenders, ...sqlBuiltFromVariables((string) file_get_contents($file->getPathname()), $label));
        }
    }

    expect($offenders)->toBe([]);
});

it('catches SQL built from variables in the shapes the scan must not miss', function (string $code, bool $caught) {
    expect(sqlBuiltFromVariables("<?php\n".$code, 'x') !== [])->toBe($caught);
})->with([
    'one line' => ['DB::select("SELECT * FROM t WHERE a = $id");', true],
    'over lines' => ["DB::select(\n    'SELECT * FROM t WHERE a = '\n    .\$id\n);", true],
    'other case' => ['$q->WHERERAW("a = $x");', true],
    'orWhereRaw' => ['$q->orWhereRaw("a = {$x}");', true],
    'groupByRaw' => ['$q->groupByRaw($column);', true],
    'unprepared' => ['DB::unprepared($sql);', true],
    'bound value' => ['DB::select(\'SELECT * FROM t WHERE a = ?\', [$id]);', false],
    'builder update' => ['DB::table(\'t\')->update([\'a\' => $x]);', false],
    'reviewed' => ["// safe-sql: column from a fixed list\nDB::select(\"SELECT {\$col} FROM t\");", false],
]);

it('prints unescaped HTML only in the places reviewed for it', function () {
    $reviewed = [
        'resources/views/components/ui/icon.blade.php',   // fixed SVG paths from the component itself
        'resources/views/layouts/app.blade.php',           // navigation JSON with JSON_HEX_TAG / JSON_HEX_AMP
        'resources/views/livewire/home.blade.php',         // nl2br(e(...)): escaped first
        'resources/views/emails/advance-payment.blade.php', // nl2br(e(...)): escaped first (the advance email's lines)
        'resources/views/livewire/shell/home-page.blade.php', // each management's pages as JSON with JSON_HEX_TAG / JSON_HEX_AMP
    ];
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace('\\', '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()));
        if (str_contains($path, '/vendor/') || ! str_ends_with($path, '.blade.php')) {
            continue;
        }
        if (str_contains((string) file_get_contents($file->getPathname()), '{!!')) {
            $found[] = $path;
        }
    }

    expect(array_diff($found, $reviewed))->toBe([]);
});

it('never turns "no academies" into academy 0 (rows saved without an academy would show)', function () {
    $offenders = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        foreach (file($file->getPathname()) as $i => $line) {
            if (preg_match('/\$(allowed|academies|onlyAcademies|only|ids)\s*(\?:\s*\[0\]|===\s*\[\]\s*\?\s*\[0\])/', $line) === 1) {
                $offenders[] = str_replace(DIRECTORY_SEPARATOR, '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname())).':'.($i + 1);
            }
        }
    }

    expect($offenders)->toBe([]); // whereIn(col, []) already matches nothing
});
