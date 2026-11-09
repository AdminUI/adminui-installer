<?php

use AdminUI\AdminUIInstaller\Actions\SetupWorkspaceAction;
use AdminUI\AdminUIInstaller\Actions\UninstallAction;
use Illuminate\Support\Facades\File;

function cleanup(string $method): void
{
    $action = app(UninstallAction::class);
    (new ReflectionMethod($action, $method))->invoke($action);
}

beforeEach(function () {
    config(['adminui-installer.packagist_host' => 'packagist.evomark.co.uk']);
    File::deleteDirectory(base_path('.vscode'));
    @unlink(base_path('auth.json'));
});

afterEach(function () {
    File::deleteDirectory(base_path('.vscode'));
    @unlink(base_path('auth.json'));
});

it('deletes auth.json when AdminUI credentials were all it held', function () {
    file_put_contents(base_path('auth.json'), json_encode(['http-basic' => ['packagist.evomark.co.uk' => ['username' => 'token', 'password' => 'x']]]));

    cleanup('removePackagistCredentials');

    expect(file_exists(base_path('auth.json')))->toBeFalse();
});

it('keeps other credentials in auth.json', function () {
    file_put_contents(base_path('auth.json'), json_encode([
        'http-basic' => [
            'packagist.evomark.co.uk' => ['username' => 'token', 'password' => 'x'],
            'repo.example.com' => ['username' => 'me', 'password' => 'y'],
        ],
        'github-oauth' => ['github.com' => 'abc'],
    ]));

    cleanup('removePackagistCredentials');

    expect(json_decode(file_get_contents(base_path('auth.json')), true))->toBe([
        'http-basic' => ['repo.example.com' => ['username' => 'me', 'password' => 'y']],
        'github-oauth' => ['github.com' => 'abc'],
    ]);
});

it('leaves auth.json alone when it is missing or not valid JSON', function () {
    cleanup('removePackagistCredentials');
    expect(file_exists(base_path('auth.json')))->toBeFalse();

    file_put_contents(base_path('auth.json'), '{ not json');
    cleanup('removePackagistCredentials');
    expect(file_get_contents(base_path('auth.json')))->toBe('{ not json');
});

it('removes the whole .vscode folder when the install created extensions.json and nothing else is there', function () {
    app(SetupWorkspaceAction::class)->execute();
    expect(file_exists(base_path('.vscode/extensions.json')))->toBeTrue();

    cleanup('removeRecommendedExtensions');

    expect(file_exists(base_path('.vscode')))->toBeFalse();
});

it('keeps the user\'s own recommendations and other files', function () {
    mkdir(base_path('.vscode'));
    file_put_contents(base_path('.vscode/extensions.json'), json_encode([
        'recommendations' => ['my.extension', ...SetupWorkspaceAction::RECOMMENDED_EXTENSIONS],
        'unwantedRecommendations' => ['bad.extension'],
    ]));
    file_put_contents(base_path('.vscode/settings.json'), '{}');

    cleanup('removeRecommendedExtensions');

    expect(json_decode(file_get_contents(base_path('.vscode/extensions.json')), true))->toBe([
        'recommendations' => ['my.extension'],
        'unwantedRecommendations' => ['bad.extension'],
    ])->and(file_exists(base_path('.vscode/settings.json')))->toBeTrue();
});

it('does not touch an extensions.json that has comments', function () {
    mkdir(base_path('.vscode'));
    $jsonc = "{\n  // my picks\n  \"recommendations\": [\"vue.volar\"],\n}\n";
    file_put_contents(base_path('.vscode/extensions.json'), $jsonc);

    cleanup('removeRecommendedExtensions');

    expect(file_get_contents(base_path('.vscode/extensions.json')))->toBe($jsonc);
});

it('does nothing when there is no extensions.json', function () {
    cleanup('removeRecommendedExtensions');

    expect(file_exists(base_path('.vscode')))->toBeFalse();
});
