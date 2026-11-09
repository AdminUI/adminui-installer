<?php

namespace AdminUI\AdminUIInstaller\Actions;

use AdminUI\AdminUIInstaller\Services\CallbackOutput;
use AdminUI\AdminUIInstaller\Traits\RunsArtisanCommands;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PublishResourcesAction
{
    use RunsArtisanCommands;

    public function execute(?callable $onOutput = null)
    {
        $out = new CallbackOutput($onOutput);

        $this->artisan('vendor:publish', [
            '--tag' => 'adminui-setup-only',
            '--force' => true,
        ], $out);

        $this->artisan('vendor:publish', [
            '--tag' => 'adminui-addons-public',
            '--force' => true,
        ], $out);

        $this->artisan('vendor:publish', [
            '--tag' => ['spatie-permission-config', 'spatie-permission-migrations'],
            '--force' => true,
        ], $out);

        if (! Schema::hasTable('jobs')) {
            $this->artisan('queue:table', [], $out);
        }

        $this->artisan('vendor:publish', [
            '--tag' => 'adminui-public',
            '--force' => true,
        ], $out);

        // Anything that can't be added automatically is reported here for the developer, it doesn't stop the install
        try {
            foreach (app(UpdateLaravelBootstrapperFileAction::class)->execute()['messages'] as $message) {
                $out->writeln($message);
            }
        } catch (\Exception $e) {
            $out->writeln('Unable to update bootstrap/app.php: '.$e->getMessage());
        }

        $this->artisan('config:clear', [], $out);

        return Str::of($out->fetch())->explode("\n")->filter(fn ($item) => ! empty(trim($item)))->values();
    }
}
