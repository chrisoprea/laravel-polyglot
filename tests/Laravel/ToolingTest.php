<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Routing\Resolver;
use Symfony\Component\Yaml\Yaml;

function reroute(array $operations): void
{
    config()->set('polyglot.routing.operations', $operations);

    app()->forgetInstance(Resolver::class);
    app()->forgetInstance(Bridge::class);
}

function withNativeQueue(): void
{
    config()->set('polyglot.endpoints.go.queue', ['driver' => 'laravel-native', 'connection' => 'polyglot', 'queue' => 'identity']);
    config()->set('database.redis.polyglot', ['host' => '127.0.0.1', 'port' => 6379]);
    config()->set('database.redis.options.prefix', '');

    reroute(['identity.user.export' => 'go']);
}

it('finds no problems in the default configuration', function () {
    $this->artisan('polyglot:doctor')
        ->expectsOutputToContain('identity.user.find')
        ->expectsOutputToContain('No problems found.')
        ->assertSuccessful();
});

it('fails when native workers cannot report completions', function () {
    withNativeQueue();
    config()->set('polyglot.completions.token', null);

    $this->artisan('polyglot:doctor')->expectsOutputToContain('need the completion route and its token')->assertFailed();
});

it('fails when the native queue connection prefixes keys', function () {
    withNativeQueue();
    config()->set('polyglot.completions.token', 'secret');
    config()->set('database.redis.options.prefix', 'laravel_database_');

    $this->artisan('polyglot:doctor')->expectsOutputToContain('native workers would not see the jobs')->assertFailed();
});

it('fails on routes that cannot be served', function () {
    reroute(['identity.user.find' => 'cobol']);

    $this->artisan('polyglot:doctor')->expectsOutputToContain('has no [cobol] implementation')->assertFailed();
});

it('warns about unencrypted endpoints in production', function () {
    $this->app['env'] = 'production';
    config()->set('polyglot.endpoints.go.url', 'http://identity.internal:8080');

    $this->artisan('polyglot:doctor')->expectsOutputToContain('sends traffic unencrypted')->assertSuccessful();
});

it('writes the inventory of operations and their stage', function () {
    reroute(['identity.user.find' => ['use' => 'php', 'canary' => ['use' => 'go', 'percentage' => 5, 'by' => 'tenant'], 'shadow' => 'rust']]);

    $path = tempnam(sys_get_temp_dir(), 'inventory');

    $this->artisan('polyglot:inventory', ['--path' => $path])->assertSuccessful();

    $inventory = Yaml::parseFile($path)['operations'];

    expect(array_keys($inventory))->toBe(['identity.user.export', 'identity.user.find'])
        ->and($inventory['identity.user.export'])->toMatchArray(['mode' => 'async', 'stage' => 'php'])
        ->and($inventory['identity.user.find'])->toMatchArray([
            'implementations' => ['php', 'go', 'rust'],
            'stage' => 'migrating',
            'route' => [
                'source' => 'operation:identity.user.find',
                'use' => 'php',
                'fallback' => null,
                'canary' => ['use' => 'go', 'percentage' => 5, 'by' => 'tenant'],
                'shadow' => ['use' => 'rust', 'percentage' => 100],
            ],
        ]);

    $this->artisan('polyglot:inventory', ['--path' => $path, '--check' => true])->assertSuccessful();

    reroute(['identity.user.find' => 'go']);

    $this->artisan('polyglot:inventory', ['--path' => $path, '--check' => true])->expectsOutputToContain('out of date')->assertFailed();

    unlink($path);
});

it('fails when a TLS file cannot be read', function () {
    config()->set('polyglot.tls.ca', '/missing/ca.pem');

    $this->artisan('polyglot:doctor')->expectsOutputToContain('cannot be read')->assertFailed();
});

it('warns when the circuit state is not shared between servers', function () {
    $this->app['env'] = 'production';
    config()->set('cache.default', 'array');

    $this->artisan('polyglot:doctor')->expectsOutputToContain('is not shared between servers')->assertSuccessful();
});
