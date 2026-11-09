<?php

namespace AdminUI\AdminUIInstaller\Commands;

use AdminUI\AdminUIInstaller\Actions\UpdateLaravelBootstrapperFileAction;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'adminui:install';

    protected $description = 'Install AdminUI in a new Laravel Installation';

    public function handle(UpdateLaravelBootstrapperFileAction $action)
    {
        $result = $action->execute();

        foreach ($result['messages'] as $message) {
            $this->line($message);
        }

        $this->info($result['changed'] ? 'bootstrap/app.php updated' : 'bootstrap/app.php already up to date');
    }
}
