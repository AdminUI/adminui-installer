<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Support\JsonFile;

class CreateLocalComposerFileAction
{
    public function execute()
    {
        // LOCAL FILE
        $filepath = base_path('composer.local.json');

        // A missing file starts empty. One that exists but can't be parsed stops the install, and is left as it is.
        $json = JsonFile::read($filepath);

        if (! isset($json['repositories'])) {
            $json['repositories'] = [];
        }

        if (array_search('./packages/adminui', array_column($json['repositories'], 'url')) === false) {
            $json['repositories'][] = [
                'type' => 'path',
                'url' => './packages/adminui',
                'options' => [
                    'symlink' => true,
                ],
            ];
        }

        if (! isset($json['require'])) {
            $json['require'] = [];
        }

        if (! isset($json['require']['adminui/adminui'])) {
            $json['require']['adminui/adminui'] = '*';
        }

        JsonFile::write($filepath, $json);
    }
}
