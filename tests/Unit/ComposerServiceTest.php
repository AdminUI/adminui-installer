<?php

use AdminUI\AdminUIInstaller\Services\ComposerService;

/**
 * Points the service at a stub "composer.phar" so we can control its exit code.
 */
function stubComposer(string $php): ComposerService
{
    $root = sys_get_temp_dir().'/adminui-composer-stub-'.uniqid();
    mkdir($root.'/lib', 0775, true);
    file_put_contents($root.'/lib/composer.phar', "<?php\n".$php);
    config(['adminui-installer.root' => $root]);

    return new ComposerService;
}

it('returns the output of a successful composer run', function () {
    $output = stubComposer('echo "all good"; exit(0);')->run('update');

    expect($output->implode(''))->toContain('all good');
});

it('throws with composer\'s output when composer fails', function () {
    stubComposer('echo "Your requirements could not be resolved"; exit(2);')->run('update');
})->throws(RuntimeException::class, 'Your requirements could not be resolved');

it('allows composer to run far longer than the old five minute limit by default', function () {
    $service = stubComposer('exit(0);');

    expect((new ReflectionMethod($service, 'timeout'))->invoke($service))->toBe(1800.0);
});

it('reads the composer timeout from config, and 0 removes the limit', function (mixed $configured, ?float $expected) {
    config(['adminui-installer.composer_timeout' => $configured]);
    $service = stubComposer('exit(0);');

    expect((new ReflectionMethod($service, 'timeout'))->invoke($service))->toBe($expected);
})->with([
    'seconds' => [900, 900.0],
    'string from env' => ['1200', 1200.0],
    'zero means no limit' => [0, null],
]);

it('stops composer at the limit and explains what to do', function () {
    config(['adminui-installer.composer_timeout' => 1]);

    expect(fn () => stubComposer('sleep(5);')->run('update'))
        ->toThrow(RuntimeException::class, 'ADMINUI_INSTALLER_COMPOSER_TIMEOUT');
});
