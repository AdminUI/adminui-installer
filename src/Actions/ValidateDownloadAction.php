<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Facades\Install;

class ValidateDownloadAction
{
    /**
     * Checks the downloaded zip against the SHA-256 checksum the AdminUI server published for it. A zip that fails
     * is deleted, so it can never be unpacked later and a retry downloads it again.
     *
     * @throws \Exception When the checksum is missing or doesn't match
     */
    public function execute(string $checksum): bool
    {
        $disk = Install::getDisk();
        $zipPath = Install::getZipPath();
        $actual = is_file($disk->path($zipPath)) ? hash_file('sha256', $disk->path($zipPath)) : false;

        $zipIsValid = trim($checksum) !== '' && $actual !== false && hash_equals($actual, strtolower(trim($checksum)));

        if ($zipIsValid === false) {
            if ($disk->exists($zipPath)) {
                $disk->delete($zipPath);
            }

            throw new \Exception('Could not confirm authenticity of AdminUI package. Aborting');
        }

        return true;
    }
}
