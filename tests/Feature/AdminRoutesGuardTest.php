<?php

use AdminUI\AdminUI\Models\Admin;
use AdminUI\AdminUIInstaller\Facades\Install;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Stubs/Admin.php';

const ADMIN_ROUTES = [
    ['POST', '/install-adminui/clear-cache'],
    ['GET', '/update-adminui/check'],
    ['GET', '/update-adminui/check-v2'],
    ['GET', '/update-adminui/refresh'],
    ['POST', '/update-adminui'],
    ['POST', '/update-adminui/package'],
];

beforeEach(function () {
    Schema::create('admins', function ($table) {
        $table->id();
        $table->string('email')->nullable();
    });

    // Stand-ins for what AdminUI provides: the `adminui` middleware group and an `admin` guard
    Route::middlewareGroup('adminui', []);
    Auth::viaRequest('test-admin', fn ($request) => $request->header('X-Test-Admin') ? new GenericUser(['id' => 1]) : null);
    config(['auth.guards.admin' => ['driver' => 'test-admin', 'provider' => 'users']]);
});

function setInstalled(bool $installed, bool $withAdmin = false): void
{
    Install::shouldReceive('isInstalled')->andReturn($installed);
    Install::shouldReceive('isMigrated')->andReturn(true);

    if ($withAdmin) {
        Admin::create(['email' => 'ada@example.com']);
    }
}

it('guards every admin panel route with aui-installed, the adminui group and the admin guard', function () {
    foreach (ADMIN_ROUTES as [$method, $uri]) {
        $route = app('router')->getRoutes()->match(Request::create($uri, $method));

        expect($route->gatherMiddleware())->toBe(['aui-installed', 'adminui', 'auth:admin'], "$method $uri");
    }
});

it('leaves the registration routes outside the admin guard', function () {
    foreach ([['GET', '/install-adminui/register'], ['POST', '/install-adminui/register']] as [$method, $uri]) {
        $route = app('router')->getRoutes()->match(Request::create($uri, $method));

        expect($route->gatherMiddleware())->not->toContain('auth:admin');
    }
});

it('refuses the admin routes before AdminUI is installed, without needing its guard', function (string $method, string $uri) {
    setInstalled(false);

    $this->json($method, $uri)->assertForbidden()->assertJson(['message' => 'AdminUI is not installed.']);
})->with(ADMIN_ROUTES);

it('refuses the admin routes when no admin has been registered yet', function () {
    setInstalled(true);

    $this->postJson('/install-adminui/clear-cache')->assertForbidden();
});

it('requires a logged-in admin once installed', function (string $method, string $uri) {
    setInstalled(true, withAdmin: true);

    $this->json($method, $uri)->assertUnauthorized();
})->with(ADMIN_ROUTES);

it('lets a logged-in admin through once installed', function () {
    setInstalled(true, withAdmin: true);

    $this->postJson('/install-adminui/clear-cache', [], ['X-Test-Admin' => '1'])
        ->assertOk()
        ->assertJson(['status' => 'success']);
});
