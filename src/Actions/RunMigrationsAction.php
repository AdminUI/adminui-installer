<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Services\CallbackOutput;
use AdminUI\AdminUIInstaller\Traits\RunsArtisanCommands;
use Illuminate\Support\Str;

class RunMigrationsAction
{
    use RunsArtisanCommands;

    /**
     * WARNING: If `update` is not `true`, the database will be wiped
     */
    public function execute(bool $update = false, ?callable $onOutput = null)
    {
        $cmd = $update === true ? 'migrate' : 'migrate:fresh';
        $out = new CallbackOutput($onOutput);
        $this->artisan($cmd.' --no-interaction --force', [], $out);
        $output = $out->fetch();

        return Str::of($output)
            ->explode("\n")
            ->filter(fn ($item) => ! empty(trim($item)))
            ->values();
    }
}
