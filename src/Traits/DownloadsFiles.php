<?php

namespace AdminUI\AdminUIInstaller\Traits;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

trait DownloadsFiles
{
    /**
     * Downloads straight to disk, so a release of any size uses almost no memory. The file only appears at its
     * final path once it has arrived in full, so an interrupted download never leaves a broken zip behind.
     *
     * @throws \Exception When the server refuses the request, or the download fails part-way
     */
    protected function downloadTo(string $url, string $destination, string $token): Response
    {
        File::ensureDirectoryExists(dirname($destination));
        $partial = $destination.'.part';

        // A large download can take longer than the web server's usual time limit for a request
        @set_time_limit(0);

        try {
            $response = Http::accept('application/octet-stream')
                ->withToken($token)
                ->connectTimeout((int) config('adminui-installer.download_connect_timeout', 15))
                ->timeout((int) config('adminui-installer.download_timeout', 900))
                ->sink($partial)
                ->get($url);
        } catch (ConnectionException) {
            @unlink($partial);

            throw new \Exception('The download from the AdminUI server was interrupted or timed out. Check your connection and try again');
        }

        // On an error status the sink holds the error page, not the file
        if ($response->successful() !== true) {
            @unlink($partial);

            throw new \Exception('Unable to download install file from AdminUI Server. Aborting install');
        }

        if (! is_file($partial) || filesize($partial) === 0) {
            @unlink($partial);

            throw new \Exception('The AdminUI server sent an empty file. Aborting install');
        }

        if (! rename($partial, $destination)) {
            @unlink($partial);

            throw new \Exception("Couldn't save the download. Check the storage folder is writable");
        }

        return $response;
    }

    /**
     * Checks a downloaded file against the SHA-256 checksum the AdminUI server published for it. A file that fails
     * is deleted, so it can never be unpacked later and a retry downloads it again.
     *
     * @throws \Exception When the checksum is missing or doesn't match
     */
    protected function assertChecksum(string $path, string $checksum): void
    {
        $actual = is_file($path) ? hash_file('sha256', $path) : false;

        if (trim($checksum) === '' || $actual === false || ! hash_equals($actual, strtolower(trim($checksum)))) {
            @unlink($path);

            throw new \Exception('Could not confirm authenticity of the downloaded package. Aborting');
        }
    }
}
