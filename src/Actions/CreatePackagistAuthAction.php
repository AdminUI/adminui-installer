<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Traits\UsesLicenceKey;
use Illuminate\Support\Facades\Http;

/**
 * Requests a Composer token for AdminUI's private Packagist using the licence key, and writes it to the app's
 * `auth.json` so the dependency update can authenticate.
 */
class CreatePackagistAuthAction
{
    use UsesLicenceKey;

    public function execute(): void
    {
        $token = $this->requestToken();

        $this->writeAuthFile($token);
        $this->ignoreAuthFile();
    }

    protected function requestToken(): string
    {
        $response = Http::acceptJson()
            ->withToken($this->licenceKey())
            ->post(config('adminui-installer.packagist_token_endpoint'));

        if ($response->status() === 401) {
            throw new \Exception('This licence key is invalid. Check your credentials and try again');
        }
        if ($response->status() === 403) {
            throw new \Exception('There was a problem with your account. Please contact AdminUI Support.');
        }
        if ($response->failed()) {
            throw new \Exception('Unable to request a package token from the AdminUI server. Aborting');
        }

        $token = $response->json('data.plainToken');

        if (! is_string($token) || $token === '') {
            throw new \Exception('The AdminUI server did not return a package token. Aborting');
        }

        return $token;
    }

    /**
     * Adds the Packagist credentials, keeping anything already in the file
     */
    protected function writeAuthFile(string $token): void
    {
        $path = base_path('auth.json');
        $auth = [];

        if (is_file($path)) {
            $auth = json_decode((string) file_get_contents($path), true);

            if (! is_array($auth)) {
                throw new \Exception('The existing auth.json is not valid JSON. Fix or remove it and try again');
            }
        }

        $auth['http-basic'][config('adminui-installer.packagist_host')] = [
            'username' => 'token',
            'password' => $token,
        ];

        // Credentials: write to a private temp file first so the token is never world-readable
        $temp = $path.'.tmp';
        touch($temp);
        chmod($temp, 0600);
        file_put_contents($temp, json_encode($auth, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
        rename($temp, $path);
    }

    /**
     * Keeps the token out of version control by adding auth.json to the app's .gitignore
     */
    protected function ignoreAuthFile(): void
    {
        $path = base_path('.gitignore');

        if (! is_file($path)) {
            // Not a git-managed app, or the file was removed on purpose
            return;
        }

        $contents = (string) file_get_contents($path);

        foreach (preg_split('/\R/', $contents) as $line) {
            if (in_array(trim($line), ['auth.json', '/auth.json'], true)) {
                return;
            }
        }

        $separator = $contents === '' || str_ends_with($contents, "\n") ? '' : PHP_EOL;

        file_put_contents($path, $contents.$separator.'/auth.json'.PHP_EOL);
    }
}
