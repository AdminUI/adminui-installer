<?php

namespace AdminUI\AdminUIInstaller\Actions;

use Illuminate\Support\Facades\DB;

class CheckDatabaseConnectionAction
{
    protected ?string $reason = null;

    public function execute(): bool
    {
        $this->reason = null;

        try {
            DB::connection()->getPdo();

            return true;
        } catch (\Throwable $e) {
            // The full error goes to the log. The page only gets a reason that is safe to show to anyone.
            report($e);
            $this->reason = $this->describe($e);

            return false;
        }
    }

    /**
     * Why the last check failed, in words fit for the install page. Null when there was no failure or the cause
     * isn't recognised. The raw error names the database host and user, so it's only shown when debugging is on.
     */
    public function reason(): ?string
    {
        return $this->reason;
    }

    protected function describe(\Throwable $e): ?string
    {
        if (config('app.debug')) {
            return $e->getMessage();
        }

        $message = strtolower($e->getMessage());

        return match (true) {
            str_contains($message, 'could not find driver') => 'The PHP extension for this type of database is not installed.',
            str_contains($message, 'access denied'),
            str_contains($message, 'password authentication failed') => 'The database rejected the username or password in your .env file.',
            str_contains($message, 'unknown database'),
            str_contains($message, 'does not exist'),
            str_contains($message, 'unable to open database') => 'The database named in your .env file was not found.',
            str_contains($message, 'connection refused'),
            str_contains($message, 'getaddrinfo'),
            str_contains($message, 'timed out'),
            str_contains($message, 'no such file or directory') => 'The database server could not be reached. Check that it is running and that the host and port in your .env file are right.',
            default => null,
        };
    }
}
