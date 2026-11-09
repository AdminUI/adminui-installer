<?php

namespace AdminUI\AdminUIInstaller\Support;

/**
 * Reads and writes the JSON files the installer edits in the host app (composer.json and friends).
 *
 * Reading refuses anything it can't parse, and writing is done through a temporary file that is renamed into place,
 * so a file the installer can't fully understand is never replaced with a partial or empty one.
 */
class JsonFile
{
    /**
     * @param  bool  $mustExist  Throw when the file is missing, instead of treating it as empty
     *
     * @throws \Exception When the file is unreadable, or is not a JSON object or list
     */
    public static function read(string $path, bool $mustExist = false): array
    {
        $name = basename($path);

        if (! is_file($path)) {
            if ($mustExist) {
                throw new \Exception("Couldn't find {$name} in your project. It has not been changed");
            }

            return [];
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new \Exception("Couldn't read {$name}. It has not been changed");
        }

        if (trim($contents) === '') {
            if ($mustExist) {
                throw new \Exception("{$name} is empty. It has not been changed");
            }

            return [];
        }

        $json = json_decode($contents, true);

        if (! is_array($json)) {
            throw new \Exception("{$name} is not valid JSON (".json_last_error_msg().'). It has not been changed');
        }

        return $json;
    }

    /**
     * @throws \Exception When the file can't be written
     */
    public static function write(string $path, array $json): void
    {
        $name = basename($path);
        $temp = $path.'.tmp';
        $mode = is_file($path) ? fileperms($path) & 0777 : 0644;

        $written = file_put_contents(
            $temp,
            json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL
        );

        if ($written === false || ! chmod($temp, $mode) || ! rename($temp, $path)) {
            @unlink($temp);

            throw new \Exception("Couldn't write {$name}. Check the folder is writable");
        }
    }
}
