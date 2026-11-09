<?php

use AdminUI\AdminUIInstaller\Actions\CleanupInstallAction;
use AdminUI\AdminUIInstaller\Actions\ComposerUpdateAction;
use AdminUI\AdminUIInstaller\Actions\UpdatePackageFromUrlAction;
use AdminUI\AdminUIInstaller\Facades\Install;
use Illuminate\Support\Facades\Http;

const RELEASE_URL = 'https://management.adminui.co.uk/api/releases/v3.10.1.zip';
const BLOG_URL = 'https://management.adminui.co.uk/api/releases/adminui-blog-v1.2.0.zip';

beforeEach(function () {
    config([
        'adminui-installer.licence' => 'licence-key',
        'adminui-installer.version_endpoint' => 'https://management.adminui.co.uk/api/update',
        'adminui-installer.allowed_update_hosts' => ['management.adminui.co.uk'],
    ]);
    $this->withoutMiddleware();
    app(CleanupInstallAction::class)->execute();
});

afterEach(fn () => app(CleanupInstallAction::class)->execute());

/** The shape the AdminUI server answers with */
function serverRelease(string $releaseShasum = 'x', string $blogShasum = 'x'): array
{
    return [
        'version' => 'v3.10.1',
        'url' => RELEASE_URL,
        'shasum' => $releaseShasum,
        'changelog' => '',
        'packages' => [[
            'name' => 'Blog',
            'repo' => 'adminui-blog',
            'latest' => ['version' => 'v1.2.0', 'downloadUrl' => BLOG_URL, 'shasum' => $blogShasum, 'changelog' => ''],
        ]],
    ];
}

it('checks a package download against the checksum the server published, and deletes it on a mismatch', function () {
    Http::fake([
        'management.adminui.co.uk/api/update' => Http::response(serverRelease(blogShasum: str_repeat('0', 64))),
        BLOG_URL => Http::response('not the published package'),
    ]);

    $this->postJson('/update-adminui/package', ['name' => 'adminui-blog'])->assertServerError();

    expect(file_exists(Install::getDisk()->path('adminui-blog.zip')))->toBeFalse();
});

it('ignores the url, version and checksum in the request and uses the server\'s', function () {
    Http::fake([
        'management.adminui.co.uk/api/update' => Http::response(serverRelease(blogShasum: str_repeat('0', 64))),
        BLOG_URL => Http::response('the real package'),
        '*' => Http::response('evil', 200),
    ]);

    // The attacker's checksum matches their own file, and their url is on the approved host's lookalike
    $this->postJson('/update-adminui/package', [
        'name' => 'adminui-blog',
        'url' => 'https://evil.example/blog.zip',
        'shasum' => hash('sha256', 'evil'),
        'version' => 'v9.9.9',
    ])->assertServerError();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'evil.example'));
    Http::assertSent(fn ($request) => $request->url() === BLOG_URL);
});

it('refuses a package the server does not offer', function () {
    Http::fake(['management.adminui.co.uk/api/update' => Http::response(serverRelease())]);

    $this->postJson('/update-adminui/package', ['name' => 'adminui-unknown'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    Http::assertSentCount(1); // only the release lookup
});

it('refuses a package the server offers without a checksum', function () {
    $release = serverRelease();
    unset($release['packages'][0]['latest']['shasum']);
    Http::fake(['management.adminui.co.uk/api/update' => Http::response($release)]);

    $this->postJson('/update-adminui/package', ['name' => 'adminui-blog'])->assertUnprocessable();

    Http::assertSentCount(1);
});

it('the action refuses a download that does not match the checksum it was given', function () {
    Http::fake([BLOG_URL => Http::response('some package')]);

    expect(fn () => app(UpdatePackageFromUrlAction::class)->execute('adminui-blog', BLOG_URL, hash('sha256', 'other'), 'v1.2.0'))
        ->toThrow(Exception::class, 'Could not confirm authenticity');

    expect(file_exists(Install::getDisk()->path('adminui-blog.zip')))->toBeFalse();
});

it('the action refuses a download when no checksum was given', function () {
    Http::fake([BLOG_URL => Http::response('some package')]);

    expect(fn () => app(UpdatePackageFromUrlAction::class)->execute('adminui-blog', BLOG_URL, '', 'v1.2.0'))
        ->toThrow(Exception::class, 'Could not confirm authenticity');
});

it('the base update checks the download against the server\'s checksum, not the one in the request', function () {
    $this->mock(ComposerUpdateAction::class)->shouldReceive('execute');
    Http::fake([
        'management.adminui.co.uk/api/update' => Http::response(serverRelease(releaseShasum: str_repeat('0', 64))),
        RELEASE_URL => Http::response('a tampered release'),
    ]);

    $this->postJson('/update-adminui', [
        'url' => RELEASE_URL,
        'version' => 'v3.10.1',
        'shasum' => hash('sha256', 'a tampered release'), // what an attacker would send to pass the check
    ])->assertJsonPath('status', 'failed')
        ->assertJsonPath('error', 'Could not confirm authenticity of AdminUI package. Aborting');

    expect(file_exists(Install::getDisk()->path(Install::getZipPath())))->toBeFalse();
});
