<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Facades\Install;
use AdminUI\AdminUIInstaller\Facades\Json;
use AdminUI\AdminUIInstaller\Support\Directory;
use ZipArchive;

class UnpackReleaseAction
{
    /**
     * Whether packages/adminui is a git checkout. That is someone's working copy: composer.local.json points at
     * it, so it is used as it is and never replaced by a release.
     */
    public function usesCheckout(): bool
    {
        return is_dir(base_path('packages/adminui/.git'));
    }

    /**
     * @return bool False when a git checkout of AdminUI is in place, so nothing was unpacked
     */
    public function execute(): bool
    {
        $destinationPath = base_path('packages/adminui');

        if ($this->usesCheckout()) {
            Json::setField(field: 'installSize', data: Install::getDirectorySize($destinationPath));
            app(CleanupInstallAction::class)->execute();

            return false;
        }

        $disk = Install::getDisk();
        $relativeExtractPath = Install::getExtractPath();

        $archive = new ZipArchive;
        if ($archive->open($disk->path(Install::getZipPath())) !== true) {
            throw new \Exception('Unable to extract download package');
        }

        // Anything left by an earlier run that stopped part-way must not mix into this one
        if ($disk->exists($relativeExtractPath)) {
            $disk->deleteDirectory($relativeExtractPath);
        }

        $extractPath = $disk->path($relativeExtractPath);

        $archive->extractTo($extractPath);
        $archive->close();

        Directory::replace($extractPath, $destinationPath);

        Json::setField(field: 'installSize', data: Install::getDirectorySize($destinationPath));

        // The zip and the extracted copy are no longer needed
        app(CleanupInstallAction::class)->execute();

        return true;
    }
}
