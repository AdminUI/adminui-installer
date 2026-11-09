<?php

use AdminUI\AdminUIInstaller\Actions\UpdatePackageFromUrlAction;
use AdminUI\AdminUIInstaller\Rules\ValidPackageName;
use Illuminate\Support\Facades\Http;

it('allows plain package names', function (string $name) {
    expect(ValidPackageName::allows($name))->toBeTrue();
})->with(['blog', 'ecommerce', 'adminui-blog', 'Support_2', 'a', str_repeat('a', 64)]);

it('rejects names that are not plain folder names', function (mixed $name) {
    expect(ValidPackageName::allows($name))->toBeFalse();
})->with([
    'parent folder' => '..',
    'traversal' => '../../app',
    'nested' => 'blog/extra',
    'absolute' => '/etc',
    'backslash' => 'blog\\extra',
    'dot' => 'blog.old',
    'hidden' => '.git',
    'leading hyphen' => '-blog',
    'space' => 'my blog',
    'trailing newline' => "blog\n",
    'null byte' => "blog\0",
    'too long' => str_repeat('a', 65),
    'empty' => '',
    'base app' => 'adminui',
    'base app, other case' => 'AdminUI',
    'test folder' => 'blog-test',
    'not a string' => [['blog']],
    'null' => [null],
]);

it('rejects an invalid name on the package route before anything is downloaded', function () {
    Http::fake();
    config([
        'adminui-installer.licence' => 'secret-licence',
        'adminui-installer.allowed_update_hosts' => ['management.adminui.co.uk'],
    ]);
    $this->withoutMiddleware();

    $this->postJson('/update-adminui/package', [
        'name' => '../../app',
    ])->assertUnprocessable()->assertJsonValidationErrors('name');

    Http::assertNothingSent();
});

it('refuses an invalid name in the action too, before downloading or touching any folder', function () {
    Http::fake();
    config([
        'adminui-installer.licence' => 'secret-licence',
        'adminui-installer.allowed_update_hosts' => ['management.adminui.co.uk'],
    ]);

    expect(fn () => app(UpdatePackageFromUrlAction::class)->execute('../../app', 'https://management.adminui.co.uk/blog.zip', 'abc', '1.0.0'))
        ->toThrow(Exception::class, 'not a valid package name');

    Http::assertNothingSent();
});
