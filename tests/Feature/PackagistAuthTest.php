<?php

use AdminUI\AdminUIInstaller\Actions\CreatePackagistAuthAction;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    @unlink(base_path('auth.json'));
    config([
        'adminui-installer.licence' => 'licence-key',
        'adminui-installer.packagist_token_endpoint' => 'https://management.test/api/packagist/token',
        'adminui-installer.packagist_host' => 'packagist.evomark.co.uk',
    ]);
});

afterEach(function () {
    @unlink(base_path('auth.json'));
    @unlink(base_path('.gitignore'));
});

it('requests a token with the licence key and writes auth.json', function () {
    Http::fake(['management.test/*' => Http::response(['status' => 'success', 'data' => ['plainToken' => 'secret-token']])]);

    app(CreatePackagistAuthAction::class)->execute();

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://management.test/api/packagist/token'
        && $request->hasHeader('Authorization', 'Bearer licence-key'));

    expect(json_decode(file_get_contents(base_path('auth.json')), true))->toBe([
        'http-basic' => ['packagist.evomark.co.uk' => ['username' => 'token', 'password' => 'secret-token']],
    ]);
    expect(fileperms(base_path('auth.json')) & 0777)->toBe(0600);
});

it('keeps existing credentials in auth.json', function () {
    file_put_contents(base_path('auth.json'), json_encode(['github-oauth' => ['github.com' => 'abc']]));
    Http::fake(['*' => Http::response(['data' => ['plainToken' => 'secret-token']])]);

    app(CreatePackagistAuthAction::class)->execute();

    $auth = json_decode(file_get_contents(base_path('auth.json')), true);
    expect($auth['github-oauth']['github.com'])->toBe('abc')
        ->and($auth['http-basic']['packagist.evomark.co.uk']['password'])->toBe('secret-token');
});

it('fails clearly without touching auth.json when the licence is rejected', function (int $status, string $message) {
    Http::fake(['*' => Http::response([], $status)]);

    expect(fn () => app(CreatePackagistAuthAction::class)->execute())->toThrow(Exception::class, $message);
    expect(file_exists(base_path('auth.json')))->toBeFalse();
})->with([
    [401, 'licence key is invalid'],
    [403, 'problem with your account'],
    [500, 'Unable to request'],
]);

it('fails when the response has no token', function () {
    Http::fake(['*' => Http::response(['status' => 'success', 'data' => []])]);

    expect(fn () => app(CreatePackagistAuthAction::class)->execute())->toThrow(Exception::class, 'did not return');
    expect(file_exists(base_path('auth.json')))->toBeFalse();
});

it('adds auth.json to the app .gitignore', function () {
    file_put_contents(base_path('.gitignore'), '/vendor');
    Http::fake(['*' => Http::response(['data' => ['plainToken' => 'secret-token']])]);

    app(CreatePackagistAuthAction::class)->execute();

    expect(file_get_contents(base_path('.gitignore')))->toBe('/vendor'.PHP_EOL.'/auth.json'.PHP_EOL);
});

it('does not duplicate an existing auth.json ignore rule', function () {
    file_put_contents(base_path('.gitignore'), "/vendor\nauth.json\n");
    Http::fake(['*' => Http::response(['data' => ['plainToken' => 'secret-token']])]);

    app(CreatePackagistAuthAction::class)->execute();

    expect(file_get_contents(base_path('.gitignore')))->toBe("/vendor\nauth.json\n");
});

it('does not create a .gitignore when the app has none', function () {
    Http::fake(['*' => Http::response(['data' => ['plainToken' => 'secret-token']])]);

    app(CreatePackagistAuthAction::class)->execute();

    expect(file_exists(base_path('.gitignore')))->toBeFalse();
});
