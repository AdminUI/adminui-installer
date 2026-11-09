<?php

use AdminUI\AdminUI\Models\Admin;
use AdminUI\AdminUIInstaller\Facades\Install;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Stubs/Admin.php';

beforeEach(function () {
    Schema::create('admins', function ($table) {
        $table->id();
        $table->string('email')->nullable();
    });

    Route::middleware('aui-not-installed')->get('/guarded', fn () => 'ok');
});

function setupState(bool $installed, bool $migrated = true): void
{
    Install::shouldReceive('isInstalled')->andReturn($installed);
    Install::shouldReceive('isMigrated')->andReturn($migrated);
}

it('lets the request through when AdminUI is not installed', function () {
    setupState(false);

    $this->get('/guarded')->assertOk()->assertSee('ok');
});

it('lets the request through when the database is not migrated', function () {
    setupState(true, migrated: false);

    $this->get('/guarded')->assertOk();
});

it('lets the request through mid-install, when AdminUI is installed but no admin exists yet', function () {
    setupState(true);

    $this->get('/guarded')->assertOk();
});

it('blocks the request once AdminUI is installed and an admin exists', function () {
    setupState(true);
    Admin::create(['email' => 'ada@example.com']);

    $this->getJson('/guarded')
        ->assertForbidden()
        ->assertJson(['message' => 'AdminUI is already installed and an admin account has been registered.']);
});

it('sends browsers to the admin login when it exists, and answers 403 when it does not', function () {
    setupState(true);
    Admin::create(['email' => 'ada@example.com']);

    $this->get('/guarded')->assertForbidden();

    Route::get('/admin/login', fn () => 'login')->name('admin.login');
    app('router')->getRoutes()->refreshNameLookups();
    $this->get('/guarded')->assertRedirect(route('admin.login'));
});
