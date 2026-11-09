<?php

use AdminUI\AdminUIInstaller\Actions\CleanupInstallAction;
use AdminUI\AdminUIInstaller\Actions\UnpackReleaseAction;
use AdminUI\AdminUIInstaller\Actions\UpdatePackageFromUrlAction;
use AdminUI\AdminUIInstaller\Actions\UpdateVersionEntryAction;
use AdminUI\AdminUIInstaller\Facades\Install;
use AdminUI\AdminUIInstaller\Facades\Json;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    File::deleteDirectory(base_path('packages'));
    app(CleanupInstallAction::class)->execute();
});

afterEach(function () {
    File::deleteDirectory(base_path('packages'));
    app(CleanupInstallAction::class)->execute();
});

function releaseZip(): void
{
    $path = Install::getDisk()->path(Install::getZipPath());
    File::ensureDirectoryExists(dirname($path));
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('composer.json', '{"name":"adminui/adminui"}');
    $zip->close();
}

it('clears leftovers from an earlier failed run, and cleans up its own files afterwards', function () {
    releaseZip();
    $stale = Install::getDisk()->path(Install::getExtractPath().'/stale-file.php');
    File::ensureDirectoryExists(dirname($stale));
    file_put_contents($stale, 'old');

    app(UnpackReleaseAction::class)->execute();

    expect(base_path('packages/adminui/composer.json'))->toBeFile()
        ->and(base_path('packages/adminui/stale-file.php'))->not->toBeFile()
        ->and(Install::getDisk()->exists(Install::getZipPath()))->toBeFalse()
        ->and(Install::getDisk()->exists(Install::getExtractPath()))->toBeFalse()
        ->and(Json::getField('installSize'))->not->toBeEmpty();
});

it('uses a git checkout of AdminUI as it is, leaving it untouched and unpacking nothing', function () {
    releaseZip();
    File::ensureDirectoryExists(base_path('packages/adminui/.git'));
    file_put_contents(base_path('packages/adminui/work-in-progress.php'), 'mine');

    expect(app(UnpackReleaseAction::class)->usesCheckout())->toBeTrue()
        ->and(app(UnpackReleaseAction::class)->execute())->toBeFalse();

    expect(base_path('packages/adminui/work-in-progress.php'))->toBeFile()
        ->and(base_path('packages/adminui/composer.json'))->not->toBeFile()
        ->and(base_path('packages/adminui-test'))->not->toBeDirectory()
        ->and(Json::getField('installSize'))->not->toBeEmpty()
        ->and(Install::getDisk()->exists(Install::getZipPath()))->toBeFalse();
});

it('replaces an existing release folder, including one that has files in it', function () {
    releaseZip();
    File::ensureDirectoryExists(base_path('packages/adminui/old'));
    file_put_contents(base_path('packages/adminui/old/file.php'), 'old');

    expect(app(UnpackReleaseAction::class)->execute())->toBeTrue();

    expect(base_path('packages/adminui/composer.json'))->toBeFile()
        ->and(base_path('packages/adminui/old'))->not->toBeDirectory();
});

it('refuses to update a package that is a git checkout, before downloading anything', function () {
    Http::fake();
    config([
        'adminui-installer.licence' => 'key',
        'adminui-installer.allowed_update_hosts' => ['management.adminui.co.uk'],
    ]);
    File::ensureDirectoryExists(base_path('packages/adminui-blog/.git'));

    expect(fn () => app(UpdatePackageFromUrlAction::class)->execute('adminui-blog', 'https://management.adminui.co.uk/blog.zip', 'abc', 'v1'))
        ->toThrow(Exception::class, 'git checkout');

    Http::assertNothingSent();
    expect(base_path('packages/adminui-blog-test'))->not->toBeDirectory();
});

it('will not record a made-up installed version', function (string $version) {
    expect(fn () => app(UpdateVersionEntryAction::class)->execute($version))
        ->toThrow(InvalidArgumentException::class);
})->with(['', '   ']);

it('needs a version to be given', function () {
    expect(fn () => app(UpdateVersionEntryAction::class)->execute())->toThrow(ArgumentCountError::class);
});
