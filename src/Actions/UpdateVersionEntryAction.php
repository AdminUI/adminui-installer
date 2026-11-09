<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUI\Models\Configuration;

class UpdateVersionEntryAction
{
    /**
     * @throws \InvalidArgumentException When there is no version to record, rather than recording a made-up one
     */
    public function execute(string $version)
    {
        if (trim($version) === '') {
            throw new \InvalidArgumentException('No version was given to record as the installed version');
        }

        return Configuration::updateOrCreate(
            ['name' => 'installed_version'],
            ['section' => 'private', 'type' => 'text', 'label' => 'Installed Version', 'value' => $version],
        );
    }
}
