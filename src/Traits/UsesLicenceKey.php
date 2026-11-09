<?php

namespace AdminUI\AdminUIInstaller\Traits;

use Dotenv\Dotenv;

trait UsesLicenceKey
{
    /**
     * The saved licence key. Read when it is needed, not when the action is built, so a missing key is reported
     * as a clear error from the step that needs it instead of breaking the action before it runs.
     */
    protected function licenceKey(): string
    {
        $key = $this->configIsCached() ? $this->keyFromEnvFile() : config('adminui-installer.licence');

        if (! is_string($key) || trim($key) === '') {
            throw new \Exception('No AdminUI licence key was found. Add ADMINUI_LICENCE_KEY to your .env file and try again');
        }

        return $key;
    }

    protected function configIsCached(): bool
    {
        return app()->configurationIsCached();
    }

    /**
     * With cached config, a key saved by the install is invisible to config(), which still holds the value from
     * when the cache was built. The .env file always has the key that was saved last.
     */
    protected function keyFromEnvFile(): ?string
    {
        $path = app()->environmentFilePath();

        if (! is_file($path)) {
            return config('adminui-installer.licence');
        }

        try {
            $values = Dotenv::parse((string) file_get_contents($path));
        } catch (\Throwable) {
            return config('adminui-installer.licence');
        }

        return $values['ADMINUI_LICENCE_KEY'] ?? config('adminui-installer.licence');
    }
}
