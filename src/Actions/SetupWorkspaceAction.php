<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Support\JsonFile;

/**
 * This action sets up workspace-related files
 */
class SetupWorkspaceAction
{
    /**
     * Added to `.vscode/extensions.json` on install, and taken out again on uninstall
     */
    public const RECOMMENDED_EXTENSIONS = [
        'shufo.vscode-blade-formatter',
        'onecentlin.laravel-blade',
        'mehedidracula.php-namespace-resolver',
        'esbenp.prettier-vscode',
        'dbaeumer.vscode-eslint',
        'vue.volar',
    ];

    /**
     * @return bool Whether the recommendations were written. This is only a convenience, so a file it can't safely
     *              edit is skipped instead of stopping the install.
     */
    public function execute(): bool
    {
        $path = base_path('.vscode/extensions.json');

        try {
            // VS Code allows comments in this file, which can't be parsed. Leave such a file exactly as it is.
            $json = JsonFile::read($path);
        } catch (\Exception) {
            return false;
        }

        $existing = is_array($json['recommendations'] ?? null) ? $json['recommendations'] : [];

        $json['recommendations'] = array_values(array_unique([
            ...$existing,
            ...self::RECOMMENDED_EXTENSIONS,
        ]));

        if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0755, true) && ! is_dir(dirname($path))) {
            return false;
        }

        try {
            JsonFile::write($path, $json);
        } catch (\Exception) {
            return false;
        }

        return true;
    }
}
