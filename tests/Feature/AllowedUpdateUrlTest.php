<?php

use AdminUI\AdminUIInstaller\Actions\UpdatePackageFromUrlAction;
use AdminUI\AdminUIInstaller\Rules\AllowedUpdateUrl;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['adminui-installer.allowed_update_hosts' => ['management.adminui.co.uk', 'downloads.adminui.co.uk']]);
});

it('allows https links to approved hosts', function (string $url) {
    expect(AllowedUpdateUrl::allows($url))->toBeTrue();
})->with([
    'https://management.adminui.co.uk/download/blog.zip',
    'https://DOWNLOADS.adminui.co.uk/blog.zip?token=abc',
    'https://management.adminui.co.uk:443/blog.zip',
]);

it('rejects links to anywhere else', function (mixed $url) {
    expect(AllowedUpdateUrl::allows($url))->toBeFalse();
})->with([
    'other host' => 'https://evil.example/blog.zip',
    'lookalike suffix' => 'https://management.adminui.co.uk.evil.example/blog.zip',
    'lookalike prefix' => 'https://evilmanagement.adminui.co.uk/blog.zip',
    'subdomain not listed' => 'https://x.management.adminui.co.uk/blog.zip',
    'credentials trick' => 'https://management.adminui.co.uk@evil.example/blog.zip',
    'credentials on approved host' => 'https://user:pass@management.adminui.co.uk/blog.zip',
    'no scheme' => '//management.adminui.co.uk/blog.zip',
    'file scheme' => 'file:///etc/passwd',
    'not a url' => 'management.adminui.co.uk',
    'empty' => '',
    'not a string' => [['https://management.adminui.co.uk/blog.zip']],
]);

it('allows plain http only outside production', function () {
    expect(AllowedUpdateUrl::allows('http://management.adminui.co.uk/blog.zip'))->toBeTrue(); // testing env

    app()['env'] = 'production';

    expect(AllowedUpdateUrl::allows('http://management.adminui.co.uk/blog.zip'))->toBeFalse()
        ->and(AllowedUpdateUrl::allows('https://management.adminui.co.uk/blog.zip'))->toBeTrue();
});

it('matches a dev server by host and port', function () {
    config(['adminui-installer.allowed_update_hosts' => ['127.0.0.1:8099']]);

    expect(AllowedUpdateUrl::allows('http://127.0.0.1:8099/download/x.zip'))->toBeTrue()
        ->and(AllowedUpdateUrl::allows('http://127.0.0.1:9999/download/x.zip'))->toBeFalse()
        ->and(AllowedUpdateUrl::allows('http://127.0.0.1/download/x.zip'))->toBeFalse();
});

it('blocks every download when the list is empty', function () {
    config(['adminui-installer.allowed_update_hosts' => []]);

    expect(AllowedUpdateUrl::allows('https://management.adminui.co.uk/blog.zip'))->toBeFalse();
});

it('reads the allowed hosts from the environment as a comma separated list', function () {
    putenv('ADMINUI_INSTALLER_ALLOWED_UPDATE_HOSTS= a.example , b.example ,');
    $config = require dirname(__DIR__, 2).'/config/adminui-installer.php';
    putenv('ADMINUI_INSTALLER_ALLOWED_UPDATE_HOSTS');

    expect($config['allowed_update_hosts'])->toBe(['a.example', 'b.example']);
});

it('defaults to the AdminUI management server', function () {
    $config = require dirname(__DIR__, 2).'/config/adminui-installer.php';

    expect($config['allowed_update_hosts'])->toBe(['management.adminui.co.uk']);
});

it('refuses in the action too, so the licence key is never sent to an unapproved server', function () {
    Http::fake();
    config(['adminui-installer.licence' => 'secret-licence']);

    expect(fn () => app(UpdatePackageFromUrlAction::class)->execute('blog', 'https://evil.example/blog.zip', 'abc', '1.0.0'))
        ->toThrow(Exception::class, 'not from an approved AdminUI update server');

    Http::assertNothingSent();
});
