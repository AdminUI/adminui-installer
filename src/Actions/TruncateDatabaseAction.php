<?php

namespace AdminUI\AdminUIInstaller\Actions;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TruncateDatabaseAction
{
    public function execute()
    {
        $defaultId = 1000;
        $tables = [
            'accounts',
            'users',
            'account_user',
            'addresses',
            'activity_logs',
            'back_orders',
            'dispatch_notes',
            'emails',
            'failed_jobs',
            'form_failures',
            'form_submissions',
            'jobs',
            'messages',
            'notifications',
            'orders',
            'order_items',
            'order_histories',
            'order_integrations',
            'order_item_histories',
            'password_resets',
            'subscribers',
            'webhook_calls',
        ];

        // Foreign key checks are switched off so tables can be emptied in any order, and always switched back on
        Schema::disableForeignKeyConstraints();

        try {
            foreach ($tables as $table) {
                // Not every install has every table
                if (! Schema::hasTable($table)) {
                    continue;
                }

                DB::table($table)->truncate();
                $this->startIdsAt($table, $defaultId);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /**
     * Makes the next row in the table get this id. How is specific to each database; one that isn't listed keeps
     * its normal numbering.
     */
    protected function startIdsAt(string $table, int $id): void
    {
        $connection = DB::connection();
        $quoted = $connection->getQueryGrammar()->wrapTable($table);

        match ($connection->getDriverName()) {
            'mysql', 'mariadb' => $connection->statement("ALTER TABLE {$quoted} AUTO_INCREMENT = {$id}"),
            'pgsql' => $connection->statement(
                'SELECT setval(pg_get_serial_sequence(?, ?), ?, false) WHERE pg_get_serial_sequence(?, ?) IS NOT NULL',
                [$table, 'id', $id, $table, 'id'],
            ),
            'sqlite' => $this->startSqliteIdsAt($connection, $table, $id),
            default => null,
        };
    }

    protected function startSqliteIdsAt(Connection $connection, string $table, int $id): void
    {
        // The counter only exists for tables with an AUTOINCREMENT id
        if (! $connection->selectOne("SELECT 1 FROM sqlite_master WHERE name = 'sqlite_sequence'")) {
            return;
        }

        $connection->delete('DELETE FROM sqlite_sequence WHERE name = ?', [$table]);
        $connection->insert('INSERT INTO sqlite_sequence (name, seq) VALUES (?, ?)', [$table, $id - 1]);
    }
}
