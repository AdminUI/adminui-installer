<?php

namespace AdminUI\AdminUIInstaller\Actions;

use PhpToken;

/**
 * Adds what AdminUI needs to the application's `bootstrap/app.php`, without replacing the file.
 *
 * The file is read as PHP tokens and only ever has code inserted into it. Nothing in it is removed or rewritten, so
 * an application's own routes, middleware and exception handling stay as they are. A setting the application already
 * has (its own `redirectGuestsTo()` or `respond()`, say) is respected and reported, not overridden. Running it twice
 * changes nothing the second time.
 *
 * Added:
 *  - the admin route group, in `withRouting(then: ...)`
 *  - the redirect of guests on admin pages to the admin login, in `withMiddleware()`
 *  - the Inertia and SSR middleware on the web group, in `withMiddleware()`
 *  - the Inertia error pages, in `withExceptions()`
 */
class UpdateLaravelBootstrapperFileAction
{
    protected const ROUTE_GROUP = <<<'PHP'
// Add route group for creating AdminUI addons routes in the application
\Illuminate\Support\Facades\Route::middleware(['adminui', 'auth:admin'])
    ->prefix(config('adminui.prefix'))
    ->as('admin.')
    ->group(base_path('routes/admin-groups/admin.php'));
PHP;

    protected const REDIRECT_GUESTS = <<<'PHP'
// If users are trying to access an admin page, redirect them to the admin login
$middleware->redirectGuestsTo(function () {
    if (\Illuminate\Support\Facades\Route::is('admin.*')) {
        return route('admin.login');
    }

    return route('login');
});
PHP;

    protected const RESPOND = <<<'PHP'
// Allow Inertia to handle errors on the frontend when in production mode
$exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $exception, \Illuminate\Http\Request $request) {
    if (! app()->environment(['local', 'testing']) && in_array($response->getStatusCode(), [500, 503, 404, 403])) {
        return \Inertia\Inertia::render('Error', ['status' => $response->getStatusCode()])
            ->toResponse($request)
            ->setStatusCode($response->getStatusCode());
    } elseif ($response->getStatusCode() === 419) {
        return back()->with([
            'message' => 'The page expired, please try again.',
        ]);
    }

    return $response;
});
PHP;

    /** Middleware added to the web group, by short name */
    protected const WEB_MIDDLEWARE = [
        'HandleInertiaRequests' => '\App\Http\Middleware\HandleInertiaRequests',
        'DisableSsrForHumans' => '\AdminUI\AdminUI\Middleware\DisableSsrForHumans',
    ];

    protected string $code = '';

    /** @var PhpToken[] */
    protected array $tokens = [];

    /** @var array<int, array{int, string}> Text to insert, by byte offset */
    protected array $edits = [];

    /** @var string[] */
    protected array $messages = [];

    /**
     * @return array{changed: bool, messages: string[]} What was done, and anything left for the developer to check
     *
     * @throws \Exception When the file can't be read or written, or the change would leave it invalid
     */
    public function execute(): array
    {
        if (! version_compare(app()->version(), '11', '>=')) {
            return ['changed' => false, 'messages' => []];
        }

        $appFile = base_path('bootstrap/app.php');
        $contents = is_file($appFile) ? file_get_contents($appFile) : false;

        if ($contents === false || trim($contents) === '') {
            throw new \Exception("Couldn't load local bootstrap/app.php file");
        }

        $merged = $this->merge($contents);

        if ($merged === $contents) {
            return ['changed' => false, 'messages' => $this->messages];
        }

        // Never write a file that no longer parses
        try {
            PhpToken::tokenize($merged, TOKEN_PARSE);
        } catch (\ParseError $e) {
            throw new \Exception(
                'Changing bootstrap/app.php automatically would break it ('.$e->getMessage().'), so it has been left '
                .'as it is. Add the AdminUI settings to it by hand.'
            );
        }

        // Keep the original, once, in case the merged file isn't what the developer wanted
        $backup = $appFile.'.adminui-backup';
        if (! is_file($backup)) {
            copy($appFile, $backup);
            $this->messages[] = 'The original bootstrap/app.php was saved as bootstrap/app.php.adminui-backup';
        }

        $this->write($appFile, $merged);

        return ['changed' => true, 'messages' => $this->messages];
    }

    /**
     * Returns the code with the AdminUI settings added, or unchanged if there was nothing to add or nowhere safe
     * to add it. Public so the result can be inspected without touching a file.
     */
    public function merge(string $code): string
    {
        $this->code = $code;
        $this->tokens = PhpToken::tokenize($code);
        $this->edits = [];
        $this->messages = [];

        if (! str_contains($code, 'Application::configure')) {
            $this->messages[] = "bootstrap/app.php doesn't use Application::configure(), so it was not changed. "
                .'Add the AdminUI settings to it by hand.';

            return $code;
        }

        $this->mergeRouting();
        $this->mergeMiddleware();
        $this->mergeExceptions();

        return $this->applyEdits();
    }

    /* *********************************************
     * Routing
     * ******************************************* */

    protected function mergeRouting(): void
    {
        if (str_contains($this->code, 'admin-groups/admin.php')) {
            return;
        }

        $call = $this->findCall('withRouting');

        if ($call === null) {
            $this->messages[] = "Couldn't find ->withRouting() in bootstrap/app.php. Add the AdminUI admin route group by hand.";

            return;
        }

        $then = $this->namedArgument($call, 'then');

        // The application already has a `then:` closure: add the route group to the start of it
        if ($then !== null) {
            $closure = $this->closure($then);

            if ($closure === null) {
                $this->messages[] = "withRouting(then: ...) isn't a closure, so the AdminUI admin route group was not added. Add it by hand.";

                return;
            }

            $this->insertAtStartOfBody($closure, self::ROUTE_GROUP);
            $this->messages[] = 'Added the AdminUI admin route group to withRouting(then: ...)';

            return;
        }

        // Otherwise add a `then:` argument after the last one
        $open = $this->tokens[$call['open']];
        $first = $this->significant($call['open']);
        $argIndent = $first !== null && $this->tokens[$first]->line !== $open->line
            ? $this->lineIndent($this->tokens[$first]->pos)
            : $this->lineIndent($open->pos).'    ';

        $argument = "then: function () {\n".$this->indent(self::ROUTE_GROUP, '    ')."\n}";
        $last = $this->tokens[$this->significant($call['close'], -1)];

        if ($last->text === '(') {
            $this->edit($last->pos + 1, "\n".$this->indent($argument, $argIndent));
        } elseif ($last->text === ',') {
            $this->edit($last->pos + 1, "\n".$this->indent($argument, $argIndent).',');
        } else {
            $this->edit($last->pos + strlen($last->text), ",\n".$this->indent($argument, $argIndent));
        }

        $this->messages[] = 'Added the AdminUI admin route group to withRouting()';
    }

    /* *********************************************
     * Middleware
     * ******************************************* */

    protected function mergeMiddleware(): void
    {
        $call = $this->findCall('withMiddleware');

        if ($call === null) {
            // Nothing there yet: add the whole call, with the same settings
            $this->addChainCall(
                method: 'withMiddleware',
                type: '\Illuminate\Foundation\Configuration\Middleware',
                variable: 'middleware',
                body: self::REDIRECT_GUESTS."\n\n".$this->webStatement('middleware'),
                before: ['withExceptions', 'create'],
            );
            $this->messages[] = 'Added withMiddleware() with the AdminUI settings';

            return;
        }

        $first = $this->significant($call['open']);
        $closure = $first !== null ? $this->closure($first) : null;

        if ($closure === null) {
            $this->messages[] = "withMiddleware() doesn't take a closure here, so the AdminUI middleware settings were not added. Add them by hand.";

            return;
        }

        $variable = $closure['variable'] ?? 'middleware';
        $body = $this->bodyText($closure);
        $parts = [];

        if (str_contains($body, 'redirectGuestsTo')) {
            $this->messages[] = 'This application already sets redirectGuestsTo(). Check that guests on admin pages are sent to route(\'admin.login\').';
        } else {
            $parts[] = str_replace('$middleware', '$'.$variable, self::REDIRECT_GUESTS);
            $this->messages[] = 'Added the redirect of guests on admin pages to the admin login';
        }

        $webAdded = $this->mergeWebMiddleware($closure, $parts, $variable);

        if ($parts !== []) {
            $this->insertAtStartOfBody($closure, implode("\n\n", $parts));
        }

        if ($webAdded !== []) {
            $this->messages[] = 'Added '.implode(' and ', $webAdded).' to the web middleware group';
        }
    }

    /**
     * Makes sure the web group has the Inertia and SSR middleware. Adds to an existing `web(append: [...])` list,
     * or queues a new `web(append: [...])` statement. Returns the names of the middleware that were added.
     *
     * @param  string[]  $parts  Statements to add at the start of the closure
     */
    protected function mergeWebMiddleware(array $closure, array &$parts, string $variable): array
    {
        $web = $this->findCall('web', $closure['bodyOpen'], $closure['bodyClose']);
        $append = $web !== null ? $this->namedArgument($web, 'append') : null;
        $arrayOpen = $append !== null ? $this->arrayOpen($append) : null;

        // No `web(append: [...])` to extend: add one, for whichever of the middleware the closure doesn't mention
        if ($arrayOpen === null) {
            $body = $this->bodyText($closure);
            $missing = array_filter(self::WEB_MIDDLEWARE, fn ($fqn, $short) => ! str_contains($body, $short), ARRAY_FILTER_USE_BOTH);

            if ($missing !== []) {
                $parts[] = $this->webStatement($variable, $missing);
            }

            return array_keys($missing);
        }

        $arrayClose = $this->matching($arrayOpen);
        $existing = substr($this->code, $this->tokens[$arrayOpen]->pos, $this->tokens[$arrayClose]->pos - $this->tokens[$arrayOpen]->pos);
        $missing = array_filter(self::WEB_MIDDLEWARE, fn ($fqn, $short) => ! str_contains($existing, $short), ARRAY_FILTER_USE_BOTH);

        if ($missing === []) {
            return [];
        }

        $open = $this->tokens[$arrayOpen];
        $firstElement = $this->significant($arrayOpen);
        $elementIndent = $firstElement !== null && $firstElement !== $arrayClose && $this->tokens[$firstElement]->line !== $open->line
            ? $this->lineIndent($this->tokens[$firstElement]->pos)
            : $this->lineIndent($open->pos).'    ';

        $lines = array_map(fn ($fqn) => $elementIndent.$fqn.'::class', array_values($missing));
        $last = $this->tokens[$this->significant($arrayClose, -1)];

        if ($last->pos === $open->pos) {
            // An empty list
            $this->edit($open->pos + 1, "\n".implode(",\n", $lines).',');
        } elseif ($last->text === ',') {
            $this->edit($last->pos + 1, "\n".implode(",\n", $lines).',');
        } else {
            $this->edit($last->pos + strlen($last->text), ",\n".implode(",\n", $lines));
        }

        return array_keys($missing);
    }

    /**
     * @param  string[]  $middleware  Fully qualified class names
     */
    protected function webStatement(string $variable, ?array $middleware = null): string
    {
        $items = array_map(fn ($fqn) => '    '.$fqn.'::class,', array_values($middleware ?? self::WEB_MIDDLEWARE));

        return "// Load the Inertia middleware for the frontend\n\${$variable}->web(append: [\n".implode("\n", $items)."\n]);";
    }

    /* *********************************************
     * Exceptions
     * ******************************************* */

    protected function mergeExceptions(): void
    {
        $call = $this->findCall('withExceptions');

        if ($call === null) {
            $this->addChainCall(
                method: 'withExceptions',
                type: '\Illuminate\Foundation\Configuration\Exceptions',
                variable: 'exceptions',
                body: self::RESPOND,
                before: ['create'],
            );
            $this->messages[] = 'Added withExceptions() with the Inertia error pages';

            return;
        }

        $first = $this->significant($call['open']);
        $closure = $first !== null ? $this->closure($first) : null;

        if ($closure === null) {
            $this->messages[] = "withExceptions() doesn't take a closure here, so the Inertia error pages were not added. Add them by hand.";

            return;
        }

        if (str_contains($this->bodyText($closure), 'respond(')) {
            $this->messages[] = 'This application already sets $exceptions->respond(). The AdminUI Inertia error pages were not added, so check they are handled.';

            return;
        }

        $variable = $closure['variable'] ?? 'exceptions';
        $this->insertAtStartOfBody($closure, str_replace('$exceptions', '$'.$variable, self::RESPOND));
        $this->messages[] = 'Added the Inertia error pages to withExceptions()';
    }

    /* *********************************************
     * Adding a whole ->method(function () {...}) call to the chain
     * ******************************************* */

    /**
     * @param  string[]  $before  Methods to place the new call before, the first one found being used
     */
    protected function addChainCall(string $method, string $type, string $variable, string $body, array $before): void
    {
        foreach ($before as $name) {
            $anchor = $this->findCall($name);

            if ($anchor === null) {
                continue;
            }

            $offset = $this->tokens[$anchor['arrow']]->pos;
            $indent = $this->lineIndent($offset);
            $call = "->{$method}(function ({$type} \${$variable}) {\n"
                .$this->indent(str_replace('$'.($method === 'withMiddleware' ? 'middleware' : 'exceptions'), '$'.$variable, $body), $indent.'    ')
                ."\n{$indent}})\n{$indent}";

            $this->edit($offset, $call);

            return;
        }

        $this->messages[] = "Couldn't find where to add ->{$method}() in bootstrap/app.php. Add the AdminUI settings by hand.";
    }

    /* *********************************************
     * Token helpers
     * ******************************************* */

    /**
     * The next token that isn't whitespace or a comment, before or after the given index
     */
    protected function significant(int $index, int $direction = 1): ?int
    {
        for ($i = $index + $direction; isset($this->tokens[$i]); $i += $direction) {
            if (! $this->tokens[$i]->isIgnorable()) {
                return $i;
            }
        }

        return null;
    }

    /**
     * The index of the bracket that closes the one at $open
     */
    protected function matching(int $open): ?int
    {
        $depth = 0;

        for ($i = $open; isset($this->tokens[$i]); $i++) {
            $text = $this->tokens[$i]->text;

            if (in_array($text, ['(', '[', '{', '${'], true)) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true)) {
                $depth--;

                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * Finds `->name(...)` between two token indexes
     *
     * @return array{arrow: int, name: int, open: int, close: int}|null
     */
    protected function findCall(string $name, int $from = 0, ?int $to = null): ?array
    {
        $to ??= count($this->tokens);

        for ($i = $from; $i < $to; $i++) {
            if (! $this->tokens[$i]->is(T_STRING) || strcasecmp($this->tokens[$i]->text, $name) !== 0) {
                continue;
            }

            $arrow = $this->significant($i, -1);
            $open = $this->significant($i);

            if ($arrow === null || $open === null
                || ! $this->tokens[$arrow]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])
                || $this->tokens[$open]->text !== '(') {
                continue;
            }

            $close = $this->matching($open);

            if ($close !== null) {
                return ['arrow' => $arrow, 'name' => $i, 'open' => $open, 'close' => $close];
            }
        }

        return null;
    }

    /**
     * The first token of a named argument's value, such as `then:` or `append:`
     */
    protected function namedArgument(array $call, string $name): ?int
    {
        $depth = 0;

        for ($i = $call['open'] + 1; $i < $call['close']; $i++) {
            $text = $this->tokens[$i]->text;

            if (in_array($text, ['(', '[', '{', '${'], true)) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true)) {
                $depth--;
            } elseif ($depth === 0 && $this->tokens[$i]->is(T_STRING) && strcasecmp($text, $name) === 0) {
                $colon = $this->significant($i);

                if ($colon !== null && $this->tokens[$colon]->text === ':') {
                    return $this->significant($colon);
                }
            }
        }

        return null;
    }

    /**
     * The `[` that opens an array literal starting at $index, for `[...]` and `array(...)`
     */
    protected function arrayOpen(int $index): ?int
    {
        if ($this->tokens[$index]->text === '[') {
            return $index;
        }

        return null;
    }

    /**
     * A `function (...) use (...) { ... }` starting at $index. Arrow functions can't hold statements, so are not
     * treated as closures here.
     *
     * @return array{bodyOpen: int, bodyClose: int, variable: ?string}|null
     */
    protected function closure(int $index): ?array
    {
        if ($this->tokens[$index]->is(T_STATIC)) {
            $index = $this->significant($index) ?? $index;
        }

        if (! $this->tokens[$index]->is(T_FUNCTION)) {
            return null;
        }

        $paramsOpen = $this->significant($index);

        if ($paramsOpen !== null && $this->tokens[$paramsOpen]->text === '&') {
            $paramsOpen = $this->significant($paramsOpen);
        }

        if ($paramsOpen === null || $this->tokens[$paramsOpen]->text !== '(') {
            return null;
        }

        $paramsClose = $this->matching($paramsOpen);
        $variable = null;

        for ($i = $paramsOpen; $i < $paramsClose; $i++) {
            if ($this->tokens[$i]->is(T_VARIABLE)) {
                $variable = ltrim($this->tokens[$i]->text, '$');
                break;
            }
        }

        // Skip `use (...)` and a return type to reach the body
        for ($i = $paramsClose + 1; isset($this->tokens[$i]); $i++) {
            if ($this->tokens[$i]->text === '(') {
                $i = $this->matching($i);
            } elseif ($this->tokens[$i]->text === '{') {
                $close = $this->matching($i);

                return $close === null ? null : ['bodyOpen' => $i, 'bodyClose' => $close, 'variable' => $variable];
            }
        }

        return null;
    }

    protected function bodyText(array $closure): string
    {
        $open = $this->tokens[$closure['bodyOpen']];

        return substr($this->code, $open->pos + 1, $this->tokens[$closure['bodyClose']]->pos - $open->pos - 1);
    }

    /* *********************************************
     * Editing
     * ******************************************* */

    protected function insertAtStartOfBody(array $closure, string $snippet): void
    {
        $open = $this->tokens[$closure['bodyOpen']];
        $outer = $this->lineIndent($open->pos);
        $text = "\n".$this->indent($snippet, $outer.'    ');

        // An empty body gets the closing brace on its own line, anything else a blank line before its own code
        $text .= trim($this->bodyText($closure)) === '' ? "\n".$outer : "\n";

        $this->edit($open->pos + 1, $text);
    }

    protected function edit(int $offset, string $text): void
    {
        $this->edits[] = [$offset, $text];
    }

    /**
     * Applies the insertions from the end of the file backwards, so earlier offsets stay valid. Insertions at the
     * same offset keep the order they were queued in.
     */
    protected function applyEdits(): string
    {
        $edits = $this->edits;
        $order = array_keys($edits);

        usort($order, fn ($a, $b) => [$edits[$b][0], $b] <=> [$edits[$a][0], $a]);

        $code = $this->code;

        foreach ($order as $key) {
            [$offset, $text] = $edits[$key];
            $code = substr($code, 0, $offset).$text.substr($code, $offset);
        }

        return $code;
    }

    protected function lineIndent(int $offset): string
    {
        $start = strrpos(substr($this->code, 0, $offset), "\n");
        $start = $start === false ? 0 : $start + 1;

        preg_match('/^[ \t]*/', substr($this->code, $start, $offset - $start), $match);

        return $match[0];
    }

    protected function indent(string $text, string $indent): string
    {
        return preg_replace('/^(?=.)/m', $indent, $text);
    }

    /**
     * Written beside the file and renamed into place, so the app never sees a half-written bootstrap file
     */
    protected function write(string $path, string $contents): void
    {
        $temp = $path.'.tmp';
        $mode = fileperms($path) & 0777;

        if (file_put_contents($temp, $contents) === false || ! chmod($temp, $mode) || ! rename($temp, $path)) {
            @unlink($temp);

            throw new \Exception("Couldn't write bootstrap/app.php. Check the folder is writable");
        }
    }
}
