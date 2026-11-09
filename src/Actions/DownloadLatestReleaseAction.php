<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Facades\Install;
use AdminUI\AdminUIInstaller\Facades\Json;
use AdminUI\AdminUIInstaller\Traits\DownloadsFiles;
use AdminUI\AdminUIInstaller\Traits\UsesLicenceKey;

class DownloadLatestReleaseAction
{
    use DownloadsFiles;
    use UsesLicenceKey;

    public function execute()
    {
        $zipPath = Install::getZipPath();
        $releaseDetails = Json::getField('releaseDetails');

        if (empty($releaseDetails) || empty($releaseDetails['url'])) {
            throw new \Exception("Couldn't find valid release URL for download");
        }
        $url = $releaseDetails['url'];

        $response = $this->downloadTo($url, Install::getDisk()->path($zipPath), $this->licenceKey());

        Json::setField('downloadStats', Install::getDownloadStats($response));
    }
}
