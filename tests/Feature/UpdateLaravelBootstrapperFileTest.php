<?php

use AdminUI\AdminUIInstaller\Actions\UpdateLaravelBootstrapperFileAction;

function bootstrapFixture(string $name): string
{
    return file_get_contents(__DIR__.'/../Fixtures/bootstrap/'.$name.'.php');
}

function mergeInto(string $code): array
{
    $action = app(UpdateLaravelBootstrapperFileAction::class);
    $merged = $action->merge($code);
    $messages = (new ReflectionProperty($action, 'messages'))->getValue($action);

    return [$merged, $messages];
}

beforeEach(function () {
    $this->bootstrap = base_path('bootstrap/app.php');
    $this->backup = $this->bootstrap.'.adminui-backup';
    $this->original = file_get_contents($this->bootstrap);
    @unlink($this->backup);
});

afterEach(function () {
    file_put_contents($this->bootstrap, $this->original);
    @unlink($this->backup);
    @unlink($this->bootstrap.'.tmp');
});

it('adds everything AdminUI needs to a stock Laravel app', function (string $fixture) {
    [$merged, $messages] = mergeInto(bootstrapFixture($fixture));

    expect($merged)
        ->toContain('routes/admin-groups/admin.php')
        ->toContain('->redirectGuestsTo(function ()')
        ->toContain("route('admin.login')")
        ->toContain('\App\Http\Middleware\HandleInertiaRequests::class')
        ->toContain('\AdminUI\AdminUI\Middleware\DisableSsrForHumans::class')
        ->toContain('$exceptions->respond(')
        ->toContain("Inertia::render('Error'");
    expect($messages)->toHaveCount(4);
})->with(['laravel-13', 'laravel-11']);

it('produces PHP that parses, for every shape of file', function (string $fixture) {
    [$merged] = mergeInto(bootstrapFixture($fixture));

    expect(fn () => PhpToken::tokenize($merged, TOKEN_PARSE))->not->toThrow(ParseError::class);
})->with(['laravel-13', 'laravel-11', 'inertia-starter-kit', 'customised', 'bare-minimum']);

it('changes nothing the second time', function (string $fixture) {
    [$once] = mergeInto(bootstrapFixture($fixture));
    [$twice, $messages] = mergeInto($once);

    expect($twice)->toBe($once);
})->with(['laravel-13', 'laravel-11', 'inertia-starter-kit', 'customised', 'bare-minimum']);

it('only ever adds to the file, never removes or rewrites what is there', function (string $fixture) {
    $original = bootstrapFixture($fixture);
    [$merged] = mergeInto($original);

    // Taking out every inserted line must give the original back, so no existing line was touched
    $remaining = $merged;
    $position = 0;
    foreach (token_get_all($original) as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $found = strpos($remaining, $text, $position);
        expect($found)->not->toBeFalse("Original text lost: {$text}");
        $position = $found + strlen($text);
    }
})->with(['laravel-13', 'laravel-11', 'inertia-starter-kit', 'customised', 'bare-minimum']);

it('keeps the app\'s own routes, middleware and comments', function () {
    [$merged] = mergeInto(bootstrapFixture('customised'));

    expect($merged)
        ->toContain("api: __DIR__.'/../routes/api.php', // our public API")
        ->toContain("Route::prefix('shop')->group(base_path('routes/shop.php'));")
        ->toContain("// The shop's own route group")
        ->toContain("\$mw->alias(['team' => \\App\\Http\\Middleware\\EnsureTeam::class]);")
        ->toContain('// Our own guest redirect');
});

it('adds the route group to an existing then: closure, using that closure\'s own style', function () {
    [$merged, $messages] = mergeInto(bootstrapFixture('customised'));

    expect($merged)->toContain("            // Add route group for creating AdminUI addons routes in the application\n            \\Illuminate\\Support\\Facades\\Route::middleware(['adminui', 'auth:admin'])")
        ->and(substr_count($merged, 'then:'))->toBe(1)
        ->and($messages)->toContain('Added the AdminUI admin route group to withRouting(then: ...)');
});

it('does not override an application\'s own guest redirect or error handling, and says so', function () {
    [$merged, $messages] = mergeInto(bootstrapFixture('customised'));

    expect($merged)->toContain("\$mw->redirectGuestsTo(fn () => route('sign-in'));")
        ->and(substr_count($merged, 'redirectGuestsTo'))->toBe(1)
        ->and(substr_count($merged, '->respond('))->toBe(1)
        ->and(implode("\n", $messages))->toContain('already sets redirectGuestsTo()')
        ->and(implode("\n", $messages))->toContain('already sets $exceptions->respond()');
});

it('adds only the web middleware that is missing from an existing list', function () {
    [$merged, $messages] = mergeInto(bootstrapFixture('inertia-starter-kit'));

    expect(substr_count($merged, 'HandleInertiaRequests'))->toBe(2) // the import and the existing entry
        ->and($merged)->toContain('AddLinkHeadersForPreloadedAssets::class,')
        ->and($merged)->toContain('\AdminUI\AdminUI\Middleware\DisableSsrForHumans::class,')
        ->and($messages)->toContain('Added DisableSsrForHumans to the web middleware group');
});

it('adds missing builder calls to a minimal file', function () {
    [$merged, $messages] = mergeInto(bootstrapFixture('bare-minimum'));

    expect($merged)->toContain('->withMiddleware(function (\Illuminate\Foundation\Configuration\Middleware $middleware)')
        ->toContain('->withExceptions(function (\Illuminate\Foundation\Configuration\Exceptions $exceptions)')
        ->and(strpos($merged, '->withMiddleware('))->toBeLessThan(strpos($merged, '->withExceptions('))
        ->and(strpos($merged, '->withExceptions('))->toBeLessThan(strpos($merged, '->create()'));
});

it('leaves a file that does not use the Laravel 11+ builder alone, and says so', function () {
    [$merged, $messages] = mergeInto(bootstrapFixture('laravel-10'));

    expect($merged)->toBe(bootstrapFixture('laravel-10'))
        ->and(implode("\n", $messages))->toContain("doesn't use Application::configure()");
});

it('does nothing when the AdminUI settings are already there', function () {
    [$merged] = mergeInto(bootstrapFixture('laravel-13'));
    // As if the old installer, or the developer, had already put them in
    [$again, $messages] = mergeInto($merged);

    expect($again)->toBe($merged)
        ->and(implode("\n", $messages))->not->toContain('Added');
});

it('writes the merged file, saving the original once', function () {
    file_put_contents($this->bootstrap, bootstrapFixture('laravel-13'));

    $result = app(UpdateLaravelBootstrapperFileAction::class)->execute();

    expect($result['changed'])->toBeTrue()
        ->and(file_get_contents($this->bootstrap))->toContain('routes/admin-groups/admin.php')
        ->and(file_get_contents($this->backup))->toBe(bootstrapFixture('laravel-13'))
        ->and(implode("\n", $result['messages']))->toContain('saved as bootstrap/app.php.adminui-backup')
        ->and(file_exists($this->bootstrap.'.tmp'))->toBeFalse();
});

it('does not touch the file or the backup on a second run', function () {
    file_put_contents($this->bootstrap, bootstrapFixture('laravel-13'));
    app(UpdateLaravelBootstrapperFileAction::class)->execute();
    $merged = file_get_contents($this->bootstrap);
    file_put_contents($this->backup, 'first backup');

    $result = app(UpdateLaravelBootstrapperFileAction::class)->execute();

    expect($result['changed'])->toBeFalse()
        ->and(file_get_contents($this->bootstrap))->toBe($merged)
        ->and(file_get_contents($this->backup))->toBe('first backup');
});

it('never overwrites an existing backup, so the very first original is kept', function () {
    file_put_contents($this->bootstrap, bootstrapFixture('laravel-13'));
    file_put_contents($this->backup, 'the first original');

    app(UpdateLaravelBootstrapperFileAction::class)->execute();

    expect(file_get_contents($this->backup))->toBe('the first original');
});

it('keeps the file\'s permissions', function () {
    file_put_contents($this->bootstrap, bootstrapFixture('laravel-13'));
    chmod($this->bootstrap, 0640);

    app(UpdateLaravelBootstrapperFileAction::class)->execute();

    expect(fileperms($this->bootstrap) & 0777)->toBe(0640);
});

it('throws and leaves the file alone when it is empty or missing', function () {
    file_put_contents($this->bootstrap, '');
    expect(fn () => app(UpdateLaravelBootstrapperFileAction::class)->execute())->toThrow(Exception::class, "Couldn't load");
    expect(file_get_contents($this->bootstrap))->toBe('');
});
