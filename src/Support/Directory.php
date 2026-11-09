<?php

namespace AdminUI\AdminUIInstaller\Support;

use Illuminate\Support\Facades\File;

class Directory
{
    /**
     * Puts the folder `$from` at `$to`, replacing whatever is there. The destination is removed first and never
     * created empty beforehand, because on Windows a folder can't be renamed onto one that already exists. If the
     * rename isn't possible (for example the two are on different drives) it is copied across instead.
     *
     * @throws \Exception When the folder can't be put in place
     */
    public static function replace(string $from, string $to): void
    {
        if (File::exists($to) && ! File::deleteDirectory($to)) {
            throw new \Exception("Couldn't remove the old copy at {$to}. Check the folder's permissions");
        }

        File::ensureDirectoryExists(dirname($to));

        if (@rename($from, $to)) {
            return;
        }

        if (! File::copyDirectory($from, $to)) {
            File::deleteDirectory($to);

            throw new \Exception("Couldn't copy the new files into {$to}. Check the folder's permissions");
        }

        File::deleteDirectory($from);
    }
}
