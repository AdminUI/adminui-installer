<?php

use AdminUI\AdminUIInstaller\Actions\CheckDatabaseConnectionAction;
use AdminUI\AdminUIInstaller\Actions\UpdateComposerFileAction;
use Illuminate\Support\Facades\DB;

function composerJson(array $json): array
{
    file_put_contents(base_path('composer.json'), json_encode($json));
    app(UpdateComposerFileAction::class)->execute();

    return json_decode(file_get_contents(base_path('composer.json')), true);
}

beforeEach(function () {
    $this->original = file_exists(base_path('composer.json')) ? file_get_contents(base_path('composer.json')) : null;
});

afterEach(function () {
    $this->original === null ? @unlink(base_path('composer.json')) : file_put_contents(base_path('composer.json'), $this->original);
});

/* *********************************************************
 * composer.json
 ********************************************************* */
it('adds the merge plugin settings and allows both plugins in a plain composer.json', function () {
    $json = composerJson(['name' => 'app/app']);

    expect($json['extra']['merge-plugin']['include'])->toBe(['composer.local.json'])
        ->and($json['config']['allow-plugins'])->toBe([
            'pixelfear/composer-dist-plugin' => true,
            'wikimedia/composer-merge-plugin' => true,
        ]);
});

it('adds composer.local.json to a merge plugin list that lacks it, keeping the app\'s own entries', function (mixed $include) {
    $json = composerJson(['extra' => ['merge-plugin' => ['include' => $include, 'recurse' => false]]]);

    expect($json['extra']['merge-plugin']['include'])->toBe(['modules/*/composer.json', 'composer.local.json'])
        ->and($json['extra']['merge-plugin']['recurse'])->toBeFalse();
})->with([
    'a list' => [['modules/*/composer.json']],
    'a single string' => 'modules/*/composer.json',
]);

it('does not add composer.local.json twice', function () {
    $json = composerJson(['extra' => ['merge-plugin' => ['include' => ['composer.local.json']]]]);

    expect($json['extra']['merge-plugin']['include'])->toBe(['composer.local.json']);
});

it('keeps the plugins the app already allows, and allow-all', function () {
    $json = composerJson(['config' => ['allow-plugins' => ['other/plugin' => true]]]);
    expect($json['config']['allow-plugins']['other/plugin'])->toBeTrue()
        ->and($json['config']['allow-plugins']['wikimedia/composer-merge-plugin'])->toBeTrue();

    expect(composerJson(['config' => ['allow-plugins' => true]])['config']['allow-plugins'])->toBeTrue();
});

it('stops, leaving composer.json alone, when the app has refused a plugin AdminUI needs', function () {
    $original = json_encode(['config' => ['allow-plugins' => ['wikimedia/composer-merge-plugin' => false]]]);
    file_put_contents(base_path('composer.json'), $original);

    expect(fn () => app(UpdateComposerFileAction::class)->execute())
        ->toThrow(Exception::class, 'wikimedia/composer-merge-plugin');

    expect(file_get_contents(base_path('composer.json')))->toBe($original);
});

/* *********************************************************
 * Database connection
 ********************************************************* */
function failingConnection(string $message): CheckDatabaseConnectionAction
{
    DB::shouldReceive('connection')->andThrow(new PDOException($message));

    return new CheckDatabaseConnectionAction;
}

it('says why the connection failed, without leaking the host or user', function (string $error, string $expected) {
    config(['app.debug' => false]);
    $action = failingConnection($error);

    expect($action->execute())->toBeFalse()
        ->and($action->reason())->toContain($expected)
        ->and($action->reason())->not->toContain('root')
        ->and($action->reason())->not->toContain('10.0.0.5');
})->with([
    'credentials' => ["SQLSTATE[HY000] [1045] Access denied for user 'root'@'10.0.0.5'", 'username or password'],
    'database name' => ['SQLSTATE[HY000] [1049] Unknown database \'shop\'', 'database named'],
    'unreachable' => ['SQLSTATE[HY000] [2002] Connection refused (10.0.0.5)', 'could not be reached'],
    'driver' => ['could not find driver', 'PHP extension'],
]);

it('gives no reason for an error it does not recognise, but still reports false', function () {
    config(['app.debug' => false]);
    $action = failingConnection('something odd');

    expect($action->execute())->toBeFalse()->and($action->reason())->toBeNull();
});

it('shows the full error when debugging is on', function () {
    config(['app.debug' => true]);
    $action = failingConnection("Access denied for user 'root'");

    $action->execute();

    expect($action->reason())->toContain("user 'root'");
});

it('has no reason when the connection works', function () {
    $action = new CheckDatabaseConnectionAction;

    expect($action->execute())->toBeTrue()->and($action->reason())->toBeNull();
});
