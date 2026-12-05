<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Driver\Http\HttpTransport;

it('merges package config with PHP as the default implementation', function () {
    expect(config('polyglot.enabled'))->toBeTrue()
        ->and(config('polyglot.routing.default'))->toBe('php');
});

it('verifies native endpoints with the configured CA and client certificate', function () {
    config()->set('polyglot.tls', ['ca' => '/etc/polyglot/ca.pem', 'cert' => '/etc/polyglot/client.pem', 'key' => '/etc/polyglot/client.key']);

    $client = (fn () => $this->client)->call(app(HttpTransport::class));

    expect($client->getConfig('verify'))->toBe('/etc/polyglot/ca.pem')
        ->and($client->getConfig('cert'))->toBe('/etc/polyglot/client.pem')
        ->and($client->getConfig('ssl_key'))->toBe('/etc/polyglot/client.key');
});

it('verifies native endpoints against the system CA bundle by default', function () {
    $client = (fn () => $this->client)->call(app(HttpTransport::class));

    expect($client->getConfig('verify'))->toBeTrue()->and($client->getConfig('cert'))->toBeNull();
});
