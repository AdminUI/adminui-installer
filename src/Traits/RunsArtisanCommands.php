<?php

namespace AdminUI\AdminUIInstaller\Traits;

use AdminUI\AdminUIInstaller\Services\CallbackOutput;
use Illuminate\Support\Facades\Artisan;

trait RunsArtisanCommands
{
    /**
     * Runs an artisan command, sending its output to $out, and stops if it reports failure. Artisan::call() only
     * returns the exit code, so without this a command that fails without throwing would pass as a finished step.
     *
     * @throws \RuntimeException With the end of the command's own output, when it exits with an error
     */
    protected function artisan(string $command, array $parameters, CallbackOutput $out): void
    {
        $offset = strlen($out->fetch());

        $code = Artisan::call($command, $parameters, $out);

        if ($code === 0) {
            return;
        }

        $name = trim(explode(' ', trim($command))[0]);
        $lines = array_filter(array_map('trim', explode("\n", substr($out->fetch(), $offset))));
        $detail = implode("\n", array_slice($lines, -10));

        throw new \RuntimeException("`artisan {$name}` failed (exit code {$code})".($detail !== '' ? ":\n{$detail}" : '.'));
    }
}
