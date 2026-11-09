<?php

use AdminUI\AdminUIInstaller\Actions\SaveLicenceKeyAction;
use Dotenv\Dotenv;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/env-test-'.uniqid();
    mkdir($this->dir);
    $this->env = $this->dir.'/.env';

    app()->useEnvironmentPath($this->dir);
    app()->loadEnvironmentFrom('.env');
});

afterEach(function () {
    @unlink($this->env);
    @rmdir($this->dir);
});

function saveKey(string $key): void
{
    app(SaveLicenceKeyAction::class)->execute($key);
}

function envValues(string $path): array
{
    return Dotenv::parse(file_get_contents($path));
}

it('adds the key and the default admin path to a .env that has neither', function () {
    file_put_contents($this->env, "APP_NAME=Acme\nAPP_ENV=local");

    saveKey('abc123');

    expect(file_get_contents($this->env))->toBe("APP_NAME=Acme\nAPP_ENV=local\nADMINUI_LICENCE_KEY=\"abc123\"\nADMINUI_PREFIX=\"admin\"\n");
});

it('replaces the existing key, quoted or not, in place', function (string $existing) {
    file_put_contents($this->env, "APP_NAME=Acme\n{$existing}\nAPP_ENV=local\n");

    saveKey('new-key');

    expect(envValues($this->env)['ADMINUI_LICENCE_KEY'])->toBe('new-key')
        ->and(substr_count(file_get_contents($this->env), 'ADMINUI_LICENCE_KEY'))->toBe(1)
        ->and(file_get_contents($this->env))->toStartWith("APP_NAME=Acme\nADMINUI_LICENCE_KEY=\"new-key\"\nAPP_ENV=local\n");
})->with([
    'quoted' => 'ADMINUI_LICENCE_KEY="old-key"',
    'unquoted' => 'ADMINUI_LICENCE_KEY=old-key',
    'with spaces' => 'ADMINUI_LICENCE_KEY = old-key',
    'exported' => 'export ADMINUI_LICENCE_KEY=old-key',
    'empty' => 'ADMINUI_LICENCE_KEY=',
]);

it('collapses duplicate lines left by earlier runs so the new key is the one that is read', function () {
    file_put_contents($this->env, "ADMINUI_LICENCE_KEY=\"stale\"\nAPP_ENV=local\nADMINUI_LICENCE_KEY=\"older\"\n");

    saveKey('fresh');

    expect(envValues($this->env)['ADMINUI_LICENCE_KEY'])->toBe('fresh')
        ->and(substr_count(file_get_contents($this->env), 'ADMINUI_LICENCE_KEY'))->toBe(1);
});

it('does not change similarly named variables', function () {
    file_put_contents($this->env, "OLD_ADMINUI_LICENCE_KEY=keep\nADMINUI_LICENCE_KEY_BACKUP=keep\n# ADMINUI_LICENCE_KEY=comment\n");

    saveKey('new');

    $env = envValues($this->env);
    expect($env['OLD_ADMINUI_LICENCE_KEY'])->toBe('keep')
        ->and($env['ADMINUI_LICENCE_KEY_BACKUP'])->toBe('keep')
        ->and($env['ADMINUI_LICENCE_KEY'])->toBe('new')
        ->and(file_get_contents($this->env))->toContain('# ADMINUI_LICENCE_KEY=comment');
});

it('keeps an admin path that was already chosen', function () {
    file_put_contents($this->env, "ADMINUI_PREFIX=manage\n");

    saveKey('abc');

    expect(envValues($this->env)['ADMINUI_PREFIX'])->toBe('manage');
});

it('reads back any key exactly as typed', function (string $key) {
    file_put_contents($this->env, "APP_NAME=Acme\n");

    saveKey($key);

    expect(envValues($this->env)['ADMINUI_LICENCE_KEY'])->toBe($key);
})->with([
    'quotes' => 'ab"cd\'ef',
    'dollar' => 'pa$$word${HOME}',
    'backslash' => 'a\\b\\\\c\\n',
    'hash and spaces' => 'abc # not a comment',
    'unicode' => 'clé-ü',
]);

it('trims whitespace around the key', function () {
    file_put_contents($this->env, '');

    saveKey("  abc123 \n");

    expect(envValues($this->env)['ADMINUI_LICENCE_KEY'])->toBe('abc123');
});

it('keeps Windows line endings', function () {
    file_put_contents($this->env, "APP_NAME=Acme\r\nADMINUI_LICENCE_KEY=old\r\nAPP_ENV=local\r\n");

    saveKey('new');

    expect(file_get_contents($this->env))->toBe("APP_NAME=Acme\r\nADMINUI_LICENCE_KEY=\"new\"\r\nAPP_ENV=local\r\nADMINUI_PREFIX=\"admin\"\n");
});

it('rejects a key that is empty or spans lines, without touching .env', function (string $key) {
    file_put_contents($this->env, "APP_NAME=Acme\n");

    expect(fn () => saveKey($key))->toThrow(InvalidArgumentException::class);
    expect(file_get_contents($this->env))->toBe("APP_NAME=Acme\n");
})->with(['empty' => '', 'spaces' => '   ', 'newline' => "abc\nINJECTED=1", 'carriage return' => "abc\rdef", 'null byte' => "ab\0c"]);

it('says so, instead of pretending to succeed, when there is no .env file', function () {
    expect(fn () => saveKey('abc'))->toThrow(Exception::class, 'Couldn\'t find the .env file');
});

it('makes the key available to later steps in the same process', function () {
    file_put_contents($this->env, '');
    config(['adminui-installer.licence' => null]);

    saveKey('abc123');

    expect(config('adminui-installer.licence'))->toBe('abc123');
});

it('rejects a multi-line key on the save-key route', function () {
    file_put_contents($this->env, '');
    $this->withoutMiddleware();

    $this->postJson('/install-adminui/save-key', ['licence_key' => "abc\nINJECTED=1"])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('licence_key');
});
