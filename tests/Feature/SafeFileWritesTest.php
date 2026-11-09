<?php

use AdminUI\AdminUIInstaller\Actions\CreateLocalComposerFileAction;
use AdminUI\AdminUIInstaller\Actions\SetupWorkspaceAction;
use AdminUI\AdminUIInstaller\Actions\UpdateComposerFileAction;
use AdminUI\AdminUIInstaller\Support\JsonFile;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->composer = base_path('composer.json');
    $this->local = base_path('composer.local.json');
    $this->originals = [
        $this->composer => file_get_contents($this->composer),
    ];
    @unlink($this->local);
    File::deleteDirectory(base_path('.vscode'));
});

afterEach(function () {
    foreach ($this->originals as $path => $contents) {
        file_put_contents($path, $contents);
    }
    @unlink($this->local);
    @unlink($this->composer.'.tmp');
    File::deleteDirectory(base_path('.vscode'));
});

/* composer.json */

it('refuses to rewrite a composer.json it cannot parse, and leaves it untouched', function (string $contents) {
    file_put_contents($this->composer, $contents);

    expect(fn () => app(UpdateComposerFileAction::class)->execute())->toThrow(Exception::class, 'composer.json');
    expect(file_get_contents($this->composer))->toBe($contents);
})->with([
    'invalid json' => '{ "require": { "php": "^8.4" ',
    'trailing comma' => '{ "require": {}, }',
    'empty file' => '',
    'not an object' => '"just a string"',
]);

it('stops with a clear error when composer.json is missing', function () {
    unlink($this->composer);

    expect(fn () => app(UpdateComposerFileAction::class)->execute())->toThrow(Exception::class, 'Couldn\'t find composer.json');
    expect(file_exists($this->composer))->toBeFalse();
});

it('keeps the rest of composer.json when adding its settings, including non-ASCII text', function () {
    file_put_contents($this->composer, json_encode(
        ['name' => 'acme/site', 'authors' => [['name' => 'José Müller']], 'require' => ['php' => '^8.4']],
        JSON_UNESCAPED_UNICODE
    ));

    app(UpdateComposerFileAction::class)->execute();

    $raw = file_get_contents($this->composer);
    $json = json_decode($raw, true);
    expect($json['name'])->toBe('acme/site')
        ->and($json['require'])->toBe(['php' => '^8.4'])
        ->and($json['extra']['merge-plugin']['include'])->toBe(['composer.local.json'])
        ->and($raw)->toContain('José Müller')
        ->and($raw)->toEndWith("}\n")
        ->and(file_exists($this->composer.'.tmp'))->toBeFalse();
});

/* composer.local.json */

it('refuses to rewrite a composer.local.json it cannot parse', function () {
    file_put_contents($this->local, '{ broken');

    expect(fn () => app(CreateLocalComposerFileAction::class)->execute())->toThrow(Exception::class, 'composer.local.json');
    expect(file_get_contents($this->local))->toBe('{ broken');
});

it('creates composer.local.json when there is none, and keeps existing entries when there is', function () {
    app(CreateLocalComposerFileAction::class)->execute();
    expect(json_decode(file_get_contents($this->local), true)['require'])->toHaveKey('adminui/adminui');

    file_put_contents($this->local, json_encode(['require' => ['acme/extra' => '^1.0']]));
    app(CreateLocalComposerFileAction::class)->execute();

    expect(json_decode(file_get_contents($this->local), true)['require'])
        ->toHaveKeys(['acme/extra', 'adminui/adminui']);
});

/* .vscode/extensions.json */

it('leaves an extensions.json with comments exactly as it is', function () {
    mkdir(base_path('.vscode'));
    $jsonc = "{\n  // my picks\n  \"recommendations\": [\"my.extension\"],\n}\n";
    file_put_contents(base_path('.vscode/extensions.json'), $jsonc);

    expect(app(SetupWorkspaceAction::class)->execute())->toBeFalse();
    expect(file_get_contents(base_path('.vscode/extensions.json')))->toBe($jsonc);
});

it('adds the recommendations to extensions.json, keeping existing ones', function () {
    mkdir(base_path('.vscode'));
    file_put_contents(base_path('.vscode/extensions.json'), json_encode(['recommendations' => ['my.extension'], 'unwantedRecommendations' => ['bad.one']]));

    expect(app(SetupWorkspaceAction::class)->execute())->toBeTrue();

    $json = json_decode(file_get_contents(base_path('.vscode/extensions.json')), true);
    expect($json['recommendations'])->toBe(['my.extension', ...SetupWorkspaceAction::RECOMMENDED_EXTENSIONS])
        ->and($json['unwantedRecommendations'])->toBe(['bad.one']);
});

it('creates .vscode/extensions.json when there is none', function () {
    expect(app(SetupWorkspaceAction::class)->execute())->toBeTrue();

    expect(json_decode(file_get_contents(base_path('.vscode/extensions.json')), true)['recommendations'])
        ->toBe(SetupWorkspaceAction::RECOMMENDED_EXTENSIONS);
});

/* JsonFile */

it('JsonFile replaces files atomically and keeps their permissions', function () {
    $path = base_path('composer.local.json');
    file_put_contents($path, '{}');
    chmod($path, 0600);

    JsonFile::write($path, ['a' => 1]);

    expect(fileperms($path) & 0777)->toBe(0600)
        ->and(file_exists($path.'.tmp'))->toBeFalse()
        ->and(JsonFile::read($path))->toBe(['a' => 1]);
});
