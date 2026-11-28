<?php

/*
 * Security review S8: the CSP has no 'unsafe-eval', so Alpine runs in Livewire's CSP-safe mode. Its expression parser
 * takes ONE expression (assignments, ? :, && ||, calls, member access, arrays, objects), and refuses:
 *  - statements: `if`, `for`, `const`/`let`, `return`, several expressions joined with `;`
 *  - functions: arrows `=>`, `function`, methods written inline in x-data (`{ open: false, toggle() { … } }`)
 *  - template strings, `new`, optional chaining
 *  - globals: window, document, Math, JSON, Date, setTimeout, localStorage, confirm, console …
 *  - assigning to a page element's properties ($el.value = …), x-html
 * Logic like that goes in an Alpine.data() component in resources/js; the view calls it by name.
 */

/** @return list<string> "file:line  attribute="value"" for every Alpine expression the CSP-safe parser refuses */
function cspUnsafeAlpine(): array
{
    $rules = [
        'statement' => '/(^|[;{]\s*)(if|for|while|const|let|var|return)\b/',
        'several expressions' => '/;\s*\S/',
        'function' => '/=>|\bfunction\b|\)\s*\{/',
        'template string or new' => '/`|\bnew\s+[A-Z]/',
        'optional chaining' => '/\?\.(?=[a-zA-Z_$\[(])/',
        'global' => '/(?<![\w.$])(window|document|globalThis|Math|JSON|Date|Number|String|Object|Array|Promise|parseInt|parseFloat|setTimeout|setInterval|clearTimeout|clearInterval|requestAnimationFrame|localStorage|sessionStorage|navigator|console|location|history|fetch|alert|confirm|prompt|Intl|encodeURIComponent|decodeURIComponent|isNaN|structuredClone)\b(?!\s*:)/',
        'element property assignment' => '/(\$el|\$refs\.\w+|\$event\.\w+|\$root)(\.\w+)+\s*=(?!=)/',
    ];
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }
        $code = file_get_contents($file->getPathname());
        // a tag runs to its closing ">", skipping quoted values and Blade output ({{ $attributes->merge(['a' => 'b']) }} has a ">")
        preg_match_all('/<([a-zA-Z][\w.:-]*)\b((?:\{\{.*?\}\}|[^>"\']|"[^"]*"|\'[^\']*\')*)>/s', $code, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($tags as $tag) {
            $component = str_starts_with($tag[1][0], 'x-'); // <x-ui.button :href="…">: Blade props, PHP, not Alpine
            preg_match_all('/\s((?:x-[\w:.-]+|@[\w.:-]+|:[\w.-]+))\s*=\s*"([^"]*)"/s', $tag[2][0], $attrs, PREG_SET_ORDER);
            foreach ($attrs as [, $name, $value]) {
                if ($name === 'x-html') {
                    $found[] = relativeView($file).':'.lineOf($code, $tag[0][1]).'  x-html';

                    continue;
                }
                $alpine = str_starts_with($name, 'x-') || str_starts_with($name, '@') || (str_starts_with($name, ':') && ! $component);
                if (! $alpine || in_array($name, ['x-ref', 'x-cloak', 'x-ignore', 'x-teleport', 'x-id', 'x-for'], true)
                    || str_starts_with($name, 'x-transition') || trim($value) === '') {
                    continue;
                }
                // Blade's Js::from / @json write JSON.parse(…) for arrays: a refused global. Arrays go in a data- attribute
                // (read in the component's init); @js() is for single values (strings, numbers, booleans).
                if (preg_match('/Js::from\(|@json\(/', $value) === 1) {
                    $found[] = relativeView($file).':'.lineOf($code, $tag[0][1]).'  '.$name.' (Js::from / @json: use a data- attribute)';

                    continue;
                }
                if (str_contains($value, '{{')) {
                    continue; // other {{ … }} output is escaped by Blade; the rest of the expression is not checked here
                }
                $bare = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/", "''", $value); // text inside quotes ('width: 40%;') is not code
                foreach ($rules as $rule => $pattern) {
                    if (preg_match($pattern, $rule === 'template string or new' ? $value : $bare) === 1) {
                        $found[] = relativeView($file).':'.lineOf($code, $tag[0][1]).'  '.$name.' ('.$rule.')';
                        break;
                    }
                }
            }
        }
    }
    sort($found);

    return $found;
}

function relativeView(SplFileInfo $file): string
{
    return str_replace('\\', '/', substr($file->getPathname(), strlen(resource_path('views')) + 1));
}

function lineOf(string $code, int $offset): int
{
    return substr_count(substr($code, 0, $offset), "\n") + 1;
}

it('writes every Alpine expression as one CSP-safe expression; logic lives in resources/js', function () {
    expect(cspUnsafeAlpine())->toBe([]);
});

it('runs Alpine in Livewire\'s CSP-safe mode', function () {
    expect(config('livewire.csp_safe'))->toBeTrue();
});

/** The CSP's script-src words of a response. */
function scriptSrc($response): array
{
    preg_match('/script-src ([^;]+)/', (string) $response->headers->get('Content-Security-Policy'), $m);

    return preg_split('/\s+/', trim($m[1] ?? ''));
}

it('sends no \'unsafe-eval\': injected markup cannot run script through Alpine', function () {
    expect(scriptSrc($this->get('/login')))->not->toContain("'unsafe-eval'");
});

it('allows eval only on a page that loads Google Maps, whose script still needs it', function () {
    \Illuminate\Support\Facades\Route::get('/_test/gmap', fn () => \Illuminate\Support\Facades\Blade::render('<x-ui.google-map :data="[]" label="Test map" />'));

    config(['services.google_maps.key' => '']);
    expect(scriptSrc($this->get('/_test/gmap')->assertOk()))->not->toContain("'unsafe-eval'"); // nothing loaded without a key

    config(['services.google_maps.key' => 'test-key']);
    $page = $this->get('/_test/gmap')->assertOk();
    expect(scriptSrc($page))->toContain("'unsafe-eval'")
        ->and($page->getContent())->toContain('data-options=')->not->toContain('JSON.parse');
});
