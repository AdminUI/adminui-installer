<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Support\JsonFile;

/**
 * This actions makes necessary changes to the the root `composer.json` file to enable key features
 */
class UpdateComposerFileAction
{
    protected const PLUGINS = ['pixelfear/composer-dist-plugin', 'wikimedia/composer-merge-plugin'];

    public function execute()
    {
        // Stops with an error, leaving composer.json as it is, if the file is missing or can't be parsed
        $json = JsonFile::read(base_path('composer.json'), mustExist: true);

        // Extras: AdminUI's local composer file has to be in the merge plugin's list, wherever the app set one up
        if (! isset($json['extra']) || ! is_array($json['extra'])) {
            $json['extra'] = [];
        }
        if (! isset($json['extra']['merge-plugin']) || ! is_array($json['extra']['merge-plugin'])) {
            $json['extra']['merge-plugin'] = [];
        }

        $include = $json['extra']['merge-plugin']['include'] ?? [];
        $include = is_array($include) ? $include : [$include];

        if (! in_array('composer.local.json', $include, true)) {
            $include[] = 'composer.local.json';
        }

        $json['extra']['merge-plugin']['include'] = array_values($include);

        // Config
        if (! isset($json['config']) || ! is_array($json['config'])) {
            $json['config'] = [];
        }

        $json['config']['allow-plugins'] = $this->allowPlugins($json['config']['allow-plugins'] ?? null);

        JsonFile::write(base_path('composer.json'), $json);
    }

    /**
     * Allows the plugins AdminUI needs. A choice the app has already made is never overridden: if it has refused
     * one of them, Composer would skip the plugin and the install would fail later and confusingly, so stop now.
     *
     * @throws \Exception When the app has refused a plugin AdminUI needs
     */
    protected function allowPlugins(mixed $current): bool|array
    {
        // `true` allows every plugin
        if ($current === true) {
            return true;
        }

        $current = is_array($current) ? $current : [];

        foreach (self::PLUGINS as $plugin) {
            if (($current[$plugin] ?? null) === false) {
                throw new \Exception("composer.json has \"{$plugin}\" set to false under config.allow-plugins, but AdminUI needs it. Set it to true and try again");
            }

            $current[$plugin] = true;
        }

        return $current;
    }
}
