<?php

use AdminUI\AdminUIInstaller\Actions\RunMigrationsAction;

beforeEach(function () {
    $this->withoutMiddleware('aui-not-installed');
});

it('refuses to run migrations until the database wipe is confirmed', function (array $body) {
    $this->mock(RunMigrationsAction::class)->shouldNotReceive('execute');

    $this->postJson(route('adminui.installer.run-migrations'), $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('confirm_wipe');
})->with([
    'nothing sent' => [[]],
    'false' => [['confirm_wipe' => false]],
    'the string false' => [['confirm_wipe' => 'false']],
]);

it('starts the migration step once the wipe is confirmed', function () {
    $this->mock(RunMigrationsAction::class);

    $this->postJson(route('adminui.installer.run-migrations'), ['confirm_wipe' => true])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/x-ndjson');
});
