<?php

use AdminUI\AdminUIInstaller\Actions\CreatePackagistAuthAction;
use AdminUI\AdminUIInstaller\Actions\DownloadLatestReleaseAction;
use AdminUI\AdminUIInstaller\Actions\GetLatestReleaseDetailsAction;
use AdminUI\AdminUIInstaller\Actions\UpdatePackageFromUrlAction;
use AdminUI\AdminUIInstaller\Facades\Json;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake();
    config(['adminui-installer.allowed_update_hosts' => ['management.adminui.co.uk']]);
    Json::set(['releaseDetails' => ['url' => 'https://management.adminui.co.uk/adminui.zip']]);
});

it('can be built without a licence key', function (string $action) {
    config(['adminui-installer.licence' => null]);

    expect(app($action))->toBeInstanceOf($action);
})->with([
    GetLatestReleaseDetailsAction::class,
    DownloadLatestReleaseAction::class,
    UpdatePackageFromUrlAction::class,
    CreatePackagistAuthAction::class,
]);

it('reports a clear error, and sends nothing, when a step needs a missing licence key', function (mixed $licence) {
    config(['adminui-installer.licence' => $licence]);

    foreach ([
        fn () => app(GetLatestReleaseDetailsAction::class)->execute(),
        fn () => app(DownloadLatestReleaseAction::class)->execute(),
        fn () => app(CreatePackagistAuthAction::class)->execute(),
        fn () => app(UpdatePackageFromUrlAction::class)->execute('blog', 'https://management.adminui.co.uk/blog.zip', 'abc', '1.0.0'),
    ] as $run) {
        expect($run)->toThrow(Exception::class, 'No AdminUI licence key was found');
    }

    Http::assertNothingSent();
})->with([null, '', '   ']);

it('still sends the key as the bearer token when one is set', function () {
    config(['adminui-installer.licence' => 'licence-key', 'adminui-installer.version_endpoint' => 'https://management.test/api/update']);
    Http::fake(['management.test/*' => Http::response(['version' => 'v4.0.0'])]);

    app(GetLatestReleaseDetailsAction::class)->execute();

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer licence-key'));
});

it('answers the package route with validation errors, not a 500, when no key is set', function () {
    config(['adminui-installer.licence' => null]);
    $this->withoutMiddleware();

    $this->postJson('/update-adminui/package', [
        'name' => '../../app',
    ])->assertUnprocessable()->assertJsonValidationErrors('name');
});
