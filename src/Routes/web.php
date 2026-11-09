<?php

use AdminUI\AdminUIInstaller\Controllers\PackageController;
use AdminUI\AdminUIInstaller\Controllers\RegisterController;
use AdminUI\AdminUIInstaller\Controllers\UpdateController;
use AdminUI\AdminUIInstaller\Controllers\UtilsController;
use Illuminate\Support\Facades\Route;

// Used by the installer itself, before an admin account exists
Route::get('/install-adminui/register', [RegisterController::class, 'index'])->name('adminui.installer.register');
Route::post('/install-adminui/register', [RegisterController::class, 'store'])->name('adminui.installer.register.store');

// Used by the AdminUI admin panel once installed. `aui-installed` goes first, so nothing else (the `adminui`
// group, the `admin` guard) is needed before AdminUI exists. Then the admin panel's own session, CSRF and login.
Route::middleware(['aui-installed', 'adminui', 'auth:admin'])->group(function () {
    Route::post('/install-adminui/clear-cache', [UtilsController::class, 'clearCache'])->name('adminui.installer.clear-cache');

    Route::get('/update-adminui/check', [UpdateController::class, 'check'])->name('adminui.update.check');
    Route::get('/update-adminui/check-v2', [UpdateController::class, 'checkV2'])->name('adminui.update.check-v2');
    Route::get('/update-adminui/refresh', [UpdateController::class, 'refresh'])->name('adminui.update.refresh');
    Route::post('/update-adminui', [UpdateController::class, 'update'])->name('adminui.update.install');

    Route::post('/update-adminui/package', PackageController::class)->name('adminui.update.package');
});
