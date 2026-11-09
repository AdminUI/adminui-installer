<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUI\Models\Configuration;
use AdminUI\AdminUIInstaller\Facades\Install;
use AdminUI\AdminUIInstaller\Rules\AllowedUpdateUrl;
use AdminUI\AdminUIInstaller\Rules\ValidPackageName;
use AdminUI\AdminUIInstaller\Support\Directory;
use AdminUI\AdminUIInstaller\Traits\DownloadsFiles;
use AdminUI\AdminUIInstaller\Traits\UsesLicenceKey;
use Illuminate\Support\Str;
use ZipArchive;

class UpdatePackageFromUrlAction
{
    use DownloadsFiles;
    use UsesLicenceKey;

    public function execute(string $name, string $url, string $shasum, string $version)
    {
        // The name becomes a folder under packages/, and is deleted and replaced there
        if (! ValidPackageName::allows($name)) {
            throw new \Exception('That is not a valid package name. Aborting');
        }

        // The licence key goes out with this request, so never to a server that isn't approved
        if (! AllowedUpdateUrl::allows($url)) {
            throw new \Exception('The package download link is not from an approved AdminUI update server. Aborting');
        }

        // A git checkout is someone's working copy, so it is never replaced
        if (is_dir(base_path('packages/'.$name.'/.git'))) {
            throw new \Exception("packages/{$name} is a git checkout, so it can't be updated here. Aborting");
        }

        $disk = Install::getDisk();
        $relativeZipPath = $name.'.zip';
        $zipPath = $disk->path($relativeZipPath);

        $this->downloadTo($url, $zipPath, $this->licenceKey());
        $this->assertChecksum($zipPath, $shasum);

        $extractPath = $disk->path($name);

        // Anything left by an earlier run that stopped part-way must not mix into this one
        if ($disk->exists($name)) {
            $disk->deleteDirectory($name);
        }

        $archive = new ZipArchive;
        if ($archive->open($zipPath) !== true) {
            throw new \Exception('Unable to extract download package');
        }
        $archive->extractTo($extractPath);
        $archive->close();

        Directory::replace($extractPath, base_path('packages/'.$name));

        Configuration::updateOrCreate(
            ['name' => 'installed_version_'.$name],
            ['section' => 'private', 'type' => 'text', 'label' => 'Installed Version of '.Str::headline($name), 'value' => $version],
        );

        // The zip is no longer needed
        $disk->delete($relativeZipPath);

        return true;
    }
}
