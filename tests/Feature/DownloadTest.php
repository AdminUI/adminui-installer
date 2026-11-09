<?php

use AdminUI\AdminUIInstaller\Actions\CleanupInstallAction;
use AdminUI\AdminUIInstaller\Actions\DownloadLatestReleaseAction;
use AdminUI\AdminUIInstaller\Actions\UpdatePackageFromUrlAction;
use AdminUI\AdminUIInstaller\Actions\ValidateDownloadAction;
use AdminUI\AdminUIInstaller\Facades\Install;
use AdminUI\AdminUIInstaller\Facades\Json;
use Symfony\Component\Process\Process;

const DOWNLOAD_PORT = 8098;
const DOWNLOAD_BASE = 'http://127.0.0.1:8098';

beforeAll(function () {
    $GLOBALS['downloadServer'] = new Process([PHP_BINARY, '-S', '127.0.0.1:'.DOWNLOAD_PORT, dirname(__DIR__).'/Stubs/download-server.php']);
    $GLOBALS['downloadServer']->start();

    for ($i = 0; $i < 50 && ! @fsockopen('127.0.0.1', DOWNLOAD_PORT); $i++) {
        usleep(100_000);
    }
});

afterAll(fn () => $GLOBALS['downloadServer']->stop());

beforeEach(function () {
    config([
        'adminui-installer.licence' => 'licence-key',
        'adminui-installer.download_timeout' => 30,
        'adminui-installer.allowed_update_hosts' => ['127.0.0.1:'.DOWNLOAD_PORT],
    ]);
    app(CleanupInstallAction::class)->execute();
});

afterEach(fn () => app(CleanupInstallAction::class)->execute());

function releaseAt(string $path): void
{
    Json::set(['releaseDetails' => ['url' => DOWNLOAD_BASE.$path]]);
}

function downloadedFiles(): array
{
    return array_values(array_filter(scandir(Install::getDisk()->path('')), fn ($f) => ! in_array($f, ['.', '..'])));
}

it('downloads a large release to disk without holding it in memory', function () {
    releaseAt('/big');
    memory_reset_peak_usage();
    $before = memory_get_peak_usage();

    app(DownloadLatestReleaseAction::class)->execute();

    $used = memory_get_peak_usage() - $before;
    $zip = Install::getDisk()->path(Install::getZipPath());

    expect(filesize($zip))->toBe(40 * 1024 * 1024)
        // The old code buffered the whole body (40MB+), this must stay far below that
        ->and($used)->toBeLessThan(10 * 1024 * 1024)
        ->and(file_exists($zip.'.part'))->toBeFalse()
        ->and(Json::getField('downloadStats'))->toStartWith('Downloaded');
});

it('leaves no file behind when the server answers with an error', function () {
    releaseAt('/missing');

    expect(fn () => app(DownloadLatestReleaseAction::class)->execute())
        ->toThrow(Exception::class, 'Unable to download install file');

    expect(downloadedFiles())->toBe([]);
});

it('leaves no file behind when the server sends nothing', function () {
    releaseAt('/empty');

    expect(fn () => app(DownloadLatestReleaseAction::class)->execute())
        ->toThrow(Exception::class, 'empty file');

    expect(downloadedFiles())->toBe([]);
});

it('reports a timed out or interrupted download, and leaves no partial file', function () {
    config(['adminui-installer.download_timeout' => 1]);
    releaseAt('/slow');

    expect(fn () => app(DownloadLatestReleaseAction::class)->execute())
        ->toThrow(Exception::class, 'interrupted or timed out');

    expect(downloadedFiles())->toBe([]);
});

it('keeps a previous good download if a retry fails', function () {
    releaseAt('/big');
    app(DownloadLatestReleaseAction::class)->execute();
    $zip = Install::getDisk()->path(Install::getZipPath());

    releaseAt('/missing');
    expect(fn () => app(DownloadLatestReleaseAction::class)->execute())->toThrow(Exception::class);

    expect(filesize($zip))->toBe(40 * 1024 * 1024);
});

it('downloads package updates the same way', function () {
    expect(fn () => app(UpdatePackageFromUrlAction::class)->execute('blog', DOWNLOAD_BASE.'/missing', 'abc', '1.0.0'))
        ->toThrow(Exception::class, 'Unable to download install file');

    expect(downloadedFiles())->toBe([]);
});

/* Verifying the download */

function bigChecksum(): string
{
    return hash('sha256', str_repeat('x', 40 * 1024 * 1024));
}

it('accepts a download that matches the published checksum, in any letter case', function (callable $format) {
    releaseAt('/big');
    app(DownloadLatestReleaseAction::class)->execute();

    expect(app(ValidateDownloadAction::class)->execute($format(bigChecksum())))->toBeTrue()
        ->and(file_exists(Install::getDisk()->path(Install::getZipPath())))->toBeTrue();
})->with([
    'as published' => [fn ($c) => $c],
    'upper case' => [fn ($c) => strtoupper($c)],
    'with spaces around it' => [fn ($c) => "  $c\n"],
]);

it('rejects a download that does not match, and deletes it so it cannot be unpacked', function (string $checksum) {
    releaseAt('/big');
    app(DownloadLatestReleaseAction::class)->execute();

    expect(fn () => app(ValidateDownloadAction::class)->execute($checksum))
        ->toThrow(Exception::class, 'Could not confirm authenticity');

    expect(downloadedFiles())->toBe([]);
})->with([
    'wrong checksum' => ['0000000000000000000000000000000000000000000000000000000000000000'],
    'empty checksum' => [''],
    'blank checksum' => ['   '],
]);

it('rejects when the downloaded file is missing', function () {
    expect(fn () => app(ValidateDownloadAction::class)->execute(bigChecksum()))
        ->toThrow(Exception::class, 'Could not confirm authenticity');
});

it('the install download step fails, deletes the file and stays unfinished when the checksum is wrong', function () {
    Json::set(['releaseDetails' => ['url' => DOWNLOAD_BASE.'/big', 'shasum' => str_repeat('0', 64)]]);

    $this->postJson('/install-adminui/download-release')->assertStatus(500);

    expect(downloadedFiles())->toBe([])
        ->and(Json::getField('downloadRelease'))->toBeNull();
});

it('the install download step fails when the release has no published checksum', function () {
    Json::set(['releaseDetails' => ['url' => DOWNLOAD_BASE.'/big']]);

    $this->postJson('/install-adminui/download-release')->assertStatus(500);

    expect(downloadedFiles())->toBe([])
        ->and(Json::getField('downloadRelease'))->toBeNull();
});
