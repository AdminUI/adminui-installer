<?php

use AdminUI\AdminUIInstaller\Actions\CreatePackagistAuthAction;
use AdminUI\AdminUIInstaller\Actions\UnpackReleaseAction;
use AdminUI\AdminUIInstaller\Traits\UsesLicenceKey;

beforeEach(function () {
    $this->withoutMiddleware();
});

it('answers a failing quick step with its own message, even with debug off', function () {
    config(['app.debug' => false]);
    $this->mock(UnpackReleaseAction::class)->shouldReceive('execute')->andThrow(new Exception('Unable to extract download package'));

    $this->postJson(route('adminui.installer.unpack-release'))
        ->assertStatus(500)
        ->assertExactJson(['message' => 'Unable to extract download package']);
});

it('answers every quick step the same way', function (string $route, string $action) {
    config(['app.debug' => false]);
    $this->mock($action)->shouldReceive('execute')->andThrow(new Exception('It broke'));

    $this->postJson(route($route))->assertStatus(500)->assertJson(['message' => 'It broke']);
})->with([
    'packagist' => ['adminui.installer.packagist-auth', CreatePackagistAuthAction::class],
    'unpack' => ['adminui.installer.unpack-release', UnpackReleaseAction::class],
]);

it('still answers a successful quick step with the status', function () {
    $this->mock(UnpackReleaseAction::class)->shouldReceive('execute');

    $this->postJson(route('adminui.installer.unpack-release'))->assertOk()->assertJsonStructure(['status']);
});

it('still answers a bad licence key with validation errors, not a failed step', function () {
    $this->postJson(route('adminui.installer.save-key'), ['licence_key' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('licence_key');
});

/* *********************************************************
 * Licence key with cached config
 ********************************************************* */
function keyReader(bool $cached = true): object
{
    return new class($cached)
    {
        use UsesLicenceKey;

        public function __construct(private bool $cached) {}

        protected function configIsCached(): bool
        {
            return $this->cached;
        }

        public function key(): string
        {
            return $this->licenceKey();
        }
    };
}

function useEnvFile(string $contents): string
{
    $env = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($env, $contents);
    app()->useEnvironmentPath(dirname($env));
    app()->loadEnvironmentFrom(basename($env));

    return $env;
}

it('reads the key from .env when config is cached, so a key saved by the install is seen', function () {
    $env = useEnvFile("APP_NAME=Test\nADMINUI_LICENCE_KEY=\"new-key\"\n");
    config(['adminui-installer.licence' => 'stale-key-from-the-cache']);

    expect(keyReader()->key())->toBe('new-key');

    unlink($env);
});

it('falls back to config when .env has no key, and ignores .env when config is not cached', function () {
    $env = useEnvFile("ADMINUI_LICENCE_KEY=\"from-env-file\"\n");
    config(['adminui-installer.licence' => 'from-config']);

    expect(keyReader(cached: false)->key())->toBe('from-config');

    file_put_contents($env, "APP_NAME=Test\n");
    expect(keyReader()->key())->toBe('from-config');

    unlink($env);
});
