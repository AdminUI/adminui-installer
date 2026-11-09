<?php

use AdminUI\AdminUIInstaller\Facades\Json;

beforeEach(function () {
    Json::set([
        'saveKey' => true,
        'installComplete' => true,
        'releaseDetails' => ['version' => 'v4.0.0', 'url' => 'https://example.test/secret-download'],
        'composerLog' => 'Loading composer repositories',
        'runMigrationsLog' => ['Migrating'],
    ]);
});

function pageStatus($response): array
{
    preg_match('/data-status="([^"]*)"/', $response->getContent(), $matches);

    return json_decode(html_entity_decode($matches[1]), true);
}

it('only exposes installComplete on the already-installed screen', function () {
    $response = $this->get('/install-adminui')->assertOk();

    expect($response->getContent())->toContain('data-page="already-installed"')
        ->and(pageStatus($response))->toBe(['installComplete' => true]);
});

it('only exposes installComplete on the register screens', function () {
    $response = $this->get('/install-adminui/register')->assertOk();

    expect(pageStatus($response))->toBe(['installComplete' => true])
        ->and($response->getContent())->not->toContain('secret-download');
});

it('still sends full progress to the install screen while installing', function () {
    Json::set(['saveKey' => true, 'releaseDetails' => ['version' => 'v4.0.0']]);

    $response = $this->get('/install-adminui')->assertOk();

    expect($response->getContent())->toContain('data-page="install"')
        ->and(pageStatus($response))->toBe(['saveKey' => true, 'releaseDetails' => ['version' => 'v4.0.0']]);
});
