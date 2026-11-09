<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Facades\Json;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class UninstallAction
{
    public function execute()
    {
        /* *********************************************
         * Wipe DB
         * ******************************************* */
        // Works on any database Laravel supports, and does nothing harmful to one that is already empty
        Artisan::call('db:wipe', [
            '--force' => true,
            '--no-interaction' => true,
        ]);

        /* *********************************************
         * Wipe published
         * ******************************************* */
        $permissionMigration = base_path('database/migrations/2000_01_01_create_permission_tables.php');
        if (file_exists($permissionMigration)) {
            unlink($permissionMigration);
        }

        $permissionConfig = config_path('permission.php');
        if (file_exists($permissionConfig)) {
            unlink($permissionConfig);
        }

        /* *********************************************
         * Delete composer file
         * ******************************************* */
        $localComposerJson = base_path('composer.local.json');
        if (file_exists($localComposerJson)) {
            unlink($localComposerJson);
        }

        /* *********************************************
         * Clear cache
         * ******************************************* */
        Artisan::call('optimize:clear');

        /* *********************************************
         * Update composer
         * ******************************************* */
        $updateComposerAction = app(ComposerUpdateAction::class);
        $updateComposerAction->execute();

        /* *********************************************
         * Erase status.json file
         * ******************************************* */
        $blankJson = (object) [];
        Json::set($blankJson);

        /* *********************************************
         * Remove credentials and workspace files
         * ******************************************* */
        $this->removePackagistCredentials();
        $this->removeRecommendedExtensions();

        /* *********************************************
         * Remove AdminUI package
         * ******************************************* */
        /** @var Filesystem */
        $packages = Storage::build([
            'driver' => 'local',
            'root' => base_path('packages'),
        ]);
        $installDirectory = 'adminui';
        $packages->deleteDirectory($installDirectory);
    }

    /**
     * Takes AdminUI's Packagist login out of auth.json. Other credentials in the file are kept, and the file is
     * only deleted if nothing else is left in it.
     */
    protected function removePackagistCredentials(): void
    {
        $path = base_path('auth.json');
        $auth = $this->readJson($path);

        if ($auth === null) {
            return;
        }

        unset($auth['http-basic'][config('adminui-installer.packagist_host')]);

        if (($auth['http-basic'] ?? null) === []) {
            unset($auth['http-basic']);
        }

        $this->writeOrDelete($path, $auth);
    }

    /**
     * Takes the extensions the install recommended out of .vscode/extensions.json, keeping anything else in it
     */
    protected function removeRecommendedExtensions(): void
    {
        $path = base_path('.vscode/extensions.json');
        $json = $this->readJson($path);

        if ($json === null || ! is_array($json['recommendations'] ?? null)) {
            return;
        }

        $json['recommendations'] = array_values(array_diff($json['recommendations'], SetupWorkspaceAction::RECOMMENDED_EXTENSIONS));

        if ($json['recommendations'] === []) {
            unset($json['recommendations']);
        }

        $this->writeOrDelete($path, $json);

        // Remove the folder too if the install created it and nothing else is in it
        if (! file_exists($path) && count(scandir(dirname($path))) === 2) {
            rmdir(dirname($path));
        }
    }

    /**
     * Null when the file is missing or can't be parsed. A file that isn't strict JSON, such as VS Code's JSON with
     * comments, is left alone rather than rewritten.
     */
    protected function readJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        return is_array($json) ? $json : null;
    }

    protected function writeOrDelete(string $path, array $json): void
    {
        if ($json === []) {
            unlink($path);

            return;
        }

        $temp = $path.'.tmp';
        file_put_contents($temp, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
        chmod($temp, fileperms($path) & 0777);
        rename($temp, $path);
    }
}
