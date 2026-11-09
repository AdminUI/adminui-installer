<?php

namespace AdminUI\AdminUIInstaller\Actions;

class SaveLicenceKeyAction
{
    protected string $env;

    public function __construct()
    {
        $this->env = app()->environmentFilePath();
    }

    /**
     * Writes the licence key to the app's .env file, replacing any key already there.
     *
     * @throws \InvalidArgumentException When the key is empty or spans more than one line
     * @throws \Exception When the .env file is missing or can't be written
     */
    public function execute(string $key): bool
    {
        $key = trim($key);

        if ($key === '' || preg_match('/[\r\n\0]/', $key) === 1) {
            throw new \InvalidArgumentException('The licence key must be a single line of text');
        }

        $contents = is_file($this->env) ? file_get_contents($this->env) : false;

        if ($contents === false) {
            throw new \Exception("Couldn't find the .env file to save your licence key in. Create one and try again");
        }

        $contents = $this->setValue($contents, 'ADMINUI_LICENCE_KEY', $key);

        // The admin panel path is only a default, so never overwrite one that has already been chosen
        if (! $this->hasValue($contents, 'ADMINUI_PREFIX')) {
            $contents = $this->setValue($contents, 'ADMINUI_PREFIX', 'admin');
        }

        // Written in place rather than renamed over, because .env is often a single-file mount (e.g. Docker)
        if (file_put_contents($this->env, $contents, LOCK_EX) === false) {
            throw new \Exception("Couldn't save your licence key. Check the .env file is writable");
        }

        // Later steps in this same process (the install command) read it from config
        config(['adminui-installer.licence' => $key]);

        return true;
    }

    protected function pattern(string $name): string
    {
        return '/^[ \t]*(?:export[ \t]+)?'.preg_quote($name, '/').'[ \t]*=/';
    }

    protected function hasValue(string $contents, string $name): bool
    {
        foreach ($this->lines($contents) as $line) {
            if (preg_match($this->pattern($name), $line) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sets NAME="value", replacing the existing line in place. Any repeated lines for the same name are removed,
     * because the first one in the file wins when .env is read, so a stale duplicate would hide the new value.
     */
    protected function setValue(string $contents, string $name, string $value): string
    {
        $output = '';
        $written = false;

        foreach ($this->lines($contents) as $line) {
            if (preg_match($this->pattern($name), $line) !== 1) {
                $output .= $line;

                continue;
            }

            if (! $written) {
                $output .= $name.'='.$this->quote($value).$this->lineEnding($line);
                $written = true;
            }
        }

        if (! $written) {
            if ($output !== '' && ! str_ends_with($output, "\n")) {
                $output .= PHP_EOL;
            }

            $output .= $name.'='.$this->quote($value).PHP_EOL;
        }

        return $output;
    }

    /**
     * Double quoted, with the characters .env treats specially escaped, so any key reads back exactly as typed
     */
    protected function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }

    /**
     * @return string[] Lines with their line endings kept
     */
    protected function lines(string $contents): array
    {
        return preg_split('/(?<=\n)/', $contents, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    protected function lineEnding(string $line): string
    {
        return match (true) {
            str_ends_with($line, "\r\n") => "\r\n",
            str_ends_with($line, "\n") => "\n",
            default => PHP_EOL,
        };
    }
}
