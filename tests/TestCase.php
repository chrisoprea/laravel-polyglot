<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Polyglot\Bridge\Laravel\PolyglotServiceProvider;

abstract class TestCase extends Orchestra
{
    public const MANIFEST = __DIR__.'/../examples/gen/php/descriptor.json';

    protected function getPackageProviders($app): array
    {
        return [PolyglotServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('polyglot.manifests', [self::MANIFEST]);
        $app['config']->set('polyglot.discover', [__DIR__.'/Fixtures']);
        $app['config']->set('polyglot.strict', true);
        $app['config']->set('polyglot.endpoints', [
            'go' => [
                'driver' => 'connect',
                'url' => env('POLYGLOT_GO_URL', 'http://127.0.0.1:1'),
                'serves' => ['identity'],
            ],
            'rust' => [
                'driver' => 'connect',
                'url' => env('POLYGLOT_RUST_URL', 'http://127.0.0.1:1'),
                'serves' => ['identity'],
            ],
        ]);
    }
}
