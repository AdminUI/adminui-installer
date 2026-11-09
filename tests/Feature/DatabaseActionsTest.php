<?php

use AdminUI\AdminUI\Models\Configuration;
use AdminUI\AdminUIInstaller\Actions\CreateFirstAdminAction;
use AdminUI\AdminUIInstaller\Actions\TruncateDatabaseAction;
use AdminUI\AdminUIInstaller\Actions\UninstallAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Stubs/Configuration.php';

/* *********************************************************
 * CreateFirstAdminAction: company setting
 ********************************************************* */
function companySaver(): object
{
    return new class extends CreateFirstAdminAction
    {
        public function save(string $company): void
        {
            $this->saveCompanyName($company);
        }
    };
}

beforeEach(function () {
    Schema::dropIfExists('configurations');
    Schema::create('configurations', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('label')->nullable();
        $table->string('section')->nullable();
        $table->string('type')->nullable();
        $table->boolean('is_core')->default(false);
        $table->text('value')->nullable();
    });
});

it('updates the seeded company setting', function () {
    Configuration::create(['name' => 'company', 'label' => 'Company Name', 'value' => 'AdminUI']);

    companySaver()->save('Acme Ltd');

    expect(Configuration::where('name', 'company')->count())->toBe(1)
        ->and(Configuration::firstWhere('name', 'company')->value)->toBe('Acme Ltd');
});

it('creates the company setting when the seeders have not, instead of failing', function () {
    companySaver()->save('Acme Ltd');

    $config = Configuration::firstWhere('name', 'company');

    expect($config->value)->toBe('Acme Ltd')
        ->and($config->label)->toBe('Company Name')
        ->and($config->section)->toBe('details')
        ->and($config->type)->toBe('text')
        ->and((bool) $config->is_core)->toBeTrue();
});

/* *********************************************************
 * TruncateDatabaseAction
 ********************************************************* */
it('empties the tables, starts their ids at 1000, and skips tables that do not exist', function () {
    foreach (['accounts', 'users'] as $name) {
        Schema::dropIfExists($name);
    }
    Schema::create('accounts', function ($table) {
        $table->id();
        $table->string('name');
    });
    Schema::create('users', function ($table) {
        $table->id();
        $table->foreignId('account_id')->constrained('accounts');
    });
    DB::table('accounts')->insert(['name' => 'a']);
    DB::table('users')->insert(['account_id' => 1]);

    // Only two of the tables the action lists exist here
    app(TruncateDatabaseAction::class)->execute();

    expect(DB::table('accounts')->count())->toBe(0)
        ->and(DB::table('users')->count())->toBe(0);

    DB::table('accounts')->insert(['name' => 'b']);
    expect((int) DB::table('accounts')->value('id'))->toBe(1000);
});

it('switches foreign key checks back on, even when emptying a table fails', function () {
    Schema::dropIfExists('accounts');
    Schema::create('accounts', fn ($table) => $table->id());

    DB::listen(function ($query) {
        if (str_starts_with($query->sql, 'delete from "accounts"')) {
            throw new RuntimeException('boom');
        }
    });

    expect(fn () => app(TruncateDatabaseAction::class)->execute())->toThrow(RuntimeException::class);

    expect(DB::selectOne('PRAGMA foreign_keys')->foreign_keys)->toBe(1);
});

/* *********************************************************
 * UninstallAction
 ********************************************************* */
it('wipes the database without MySQL-only queries', function () {
    Schema::dropIfExists('leftovers');
    Schema::create('leftovers', fn ($table) => $table->id());

    Artisan::call('db:wipe', ['--force' => true]);

    expect(Schema::hasTable('leftovers'))->toBeFalse();
    // The uninstall's own wipe step is the same command, with no SHOW TABLES guard in front of it
    expect(file_get_contents((new ReflectionClass(UninstallAction::class))->getFileName()))->not->toContain('SHOW TABLES');
});
