<?php

use AdminUI\AdminUIInstaller\Actions\PublishResourcesAction;
use AdminUI\AdminUIInstaller\Actions\RunMigrationsAction;
use Illuminate\Support\Facades\Artisan;

/*
 * Stand-ins for the artisan commands the actions run, so a command that exits with an error (without throwing) can
 * be simulated.
 */
function fakeCommand(string $name, int $exitCode, string $output = ''): void
{
    Artisan::command($name.' {--tag=*} {--force}', function () use ($exitCode, $output) {
        foreach (array_filter(explode("\n", $output)) as $line) {
            $this->line($line);
        }

        return $exitCode;
    });
}

beforeEach(function () {
    // Nothing here may change the host app or the database
    fakeCommand('queue:table', 0);
    fakeCommand('config:clear', 0, 'Configuration cache cleared.');
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
});

it('publishes resources and returns the output when every command succeeds', function () {
    fakeCommand('vendor:publish', 0, "Copying file [a] to [b]\nPublishing complete.");

    $lines = app(PublishResourcesAction::class)->execute();

    expect($lines->all())->toContain('Publishing complete.')
        ->and($lines->all())->toContain('Configuration cache cleared.');
});

it('stops the publish step, naming the command and showing its output, when one fails', function () {
    fakeCommand('vendor:publish', 1, "Copying file [a] to [b]\nUnable to locate publishable resources.");

    expect(fn () => app(PublishResourcesAction::class)->execute())
        ->toThrow(RuntimeException::class, 'artisan vendor:publish` failed (exit code 1)');
});

it('includes only the failing command\'s own output in the error', function () {
    fakeCommand('config:clear', 0, 'earlier output');
    fakeCommand('vendor:publish', 2, 'the real problem');

    try {
        app(PublishResourcesAction::class)->execute();
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toContain('the real problem');

        return;
    }

    $this->fail('Expected the publish step to fail');
});

it('streams the output of a failing command before stopping', function () {
    fakeCommand('vendor:publish', 1, 'about to fail');
    $streamed = [];

    try {
        app(PublishResourcesAction::class)->execute(function ($text) use (&$streamed) {
            $streamed[] = $text;
        });
    } catch (RuntimeException) {
    }

    expect(implode('', $streamed))->toContain('about to fail');
});

it('stops the migration step when migrate exits with an error', function (bool $update, string $command) {
    fakeCommand($command, 1, 'SQLSTATE[42S01]: Base table or view already exists');

    expect(fn () => app(RunMigrationsAction::class)->execute(update: $update))
        ->toThrow(RuntimeException::class, "artisan {$command}` failed (exit code 1):\nSQLSTATE[42S01]");
})->with([
    'fresh install' => [false, 'migrate:fresh'],
    'update' => [true, 'migrate'],
]);

it('returns the migration output when migrate succeeds', function () {
    fakeCommand('migrate:fresh', 0, "Dropping all tables.\nRunning migrations.");

    expect(app(RunMigrationsAction::class)->execute()->all())->toBe(['Dropping all tables.', 'Running migrations.']);
});
